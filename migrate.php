<?php

/*
Накатывание миграций схемы БД.

Запуск:
  в браузере — /migrate.php?key=КЛЮЧ, ключ — константа MIGRATE_KEY
               в config/local.php (без ключа страница подскажет, что делать);
  в консоли  — php migrate.php [--status] [--baseline], ключ не нужен.

Режимы:
  (без флагов) — применить все неприменённые миграции по порядку имён;
  --status     — показать, что будет применено, ничего не выполняя;
  --baseline   — пометить все файлы применёнными, не выполняя их. Нужен один
                 раз на базе, которая уже содержит схему (см. .docs/app/deployment.md).

Файлы миграций — database/migrations/, имя вида YYYY_MM_DD_HHMMSS_описание.sql
или .php. Порядок применения — сортировка по имени, поэтому дата в начале
обязательна. Файл .php возвращает функцию: return function (PDO $pdo): void {...};

Применённые файлы записываются в таблицу schema_migrations вместе с sha256
содержимого: правка уже применённого файла подсвечивается предупреждением.

Каждая миграция выполняется в своей транзакции. Операции, которые в транзакции
не работают (PRAGMA foreign_keys, VACUUM, перестроение таблицы в SQLite),
требуют строки «-- no-transaction» в начале файла — тогда транзакция не
открывается и миграция отвечает за согласованность сама.

В отличие от server-check.php этот скрипт не автономен: ему нужен config/app.php
(ROOT, ADMIN_INITIAL_*), config/database.php (DB_PATH) и app/core/migrations.php
(применение файлов — общее с восстановлением из резервной копии). Если приложение не
стартует из-за конфига, схему всё равно чинить нечем — сначала конфиг.
*/

define('MG_IS_CLI', PHP_SAPI === 'cli');
define('MG_KEY_MIN_LENGTH', 16);
define('MG_BUSY_TIMEOUT_MS', 10000);

require __DIR__ . '/config/app.php';

if (is_file(ROOT . 'config/local.php')) {
    require ROOT . 'config/local.php';
}

require ROOT . 'config/database.php';
require ROOT . 'app/core/migrations.php';

define('MG_LOCK_PATH', ROOT . 'storage/temp/migrate.lock');

$migrateAction = resolveMigrateAction();

if (!MG_IS_CLI) {
    guardMigrateWebAccess();
}

startMigrateOutput();

$migrateLock = acquireMigrateLock();

if ($migrateLock === null) {
    failMigrate('Миграции уже выполняются другим процессом. Подождите и обновите страницу.', 423);
}

runMigrations($migrateAction);

finishMigrate(0);

// ─── Доступ по ключу ─────────────────────────────────────────────────────

/*
В браузере скрипт открывается только с ?key= из config/local.php: он меняет
структуру боевой базы. Без ключа — 403 и подсказка, где ключ записан;
сам ключ на странице не показывается.
*/
function guardMigrateWebAccess(): void
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('Content-Type: text/html; charset=utf-8');

    $configuredKey = defined('MIGRATE_KEY') ? (string)MIGRATE_KEY : '';
    $givenKey      = isset($_GET['key']) ? (string)$_GET['key'] : '';

    if (strlen($configuredKey) >= MG_KEY_MIN_LENGTH && $givenKey !== '' && hash_equals($configuredKey, $givenKey)) {
        return;
    }

    if ($givenKey !== '') {
        usleep(500000);
    }

    http_response_code(403);

    echo '<!doctype html><meta charset="utf-8"><title>Миграции закрыты ключом</title>';
    echo '<style>body{font:16px/1.6 system-ui,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem}'
        . 'code{background:#eee;padding:.1em .3em;border-radius:3px}</style>';
    echo '<h1>Миграции закрыты ключом</h1>';

    if ($configuredKey === '') {
        echo '<p>Ключ доступа ещё не задан. Скрипт меняет структуру базы, '
            . 'поэтому без ключа он не запускается.</p>'
            . '<p>Откройте <code>config/local.php</code> на сервере и добавьте строку:</p>'
            . '<pre><code>define(\'MIGRATE_KEY\', \'' . bin2hex(random_bytes(16)) . '\');</code></pre>'
            . '<p>Затем откройте этот адрес с параметром <code>?key=</code> и этим значением.</p>';
    } else {
        echo '<p>Ключ не подошёл. Он задан константой <code>MIGRATE_KEY</code> '
            . 'в файле <code>config/local.php</code> на сервере.</p>';
    }

    exit;
}

// ─── Выполнение ──────────────────────────────────────────────────────────

/*
Режим работы: apply (по умолчанию), status, baseline.
В консоли — из флагов, в браузере — из ?action=.
*/
function resolveMigrateAction(): string
{
    $raw = '';

    if (MG_IS_CLI) {
        $argv = $_SERVER['argv'] ?? [];

        if (in_array('--status', $argv, true)) {
            $raw = 'status';
        } elseif (in_array('--baseline', $argv, true)) {
            $raw = 'baseline';
        }
    } else {
        $raw = isset($_GET['action']) ? (string)$_GET['action'] : '';
    }

    return in_array($raw, ['status', 'baseline'], true) ? $raw : 'apply';
}

/*
Замок от параллельного запуска: две открытые вкладки не должны накатывать
одну и ту же миграцию одновременно. Дескриптор живёт до конца процесса.
*/
function acquireMigrateLock()
{
    $lockDir = dirname(MG_LOCK_PATH);

    if (!is_dir($lockDir) && !@mkdir($lockDir, 0775, true) && !is_dir($lockDir)) {
        failMigrate('Нет папки для файла-замка: ' . $lockDir);
    }

    $handle = @fopen(MG_LOCK_PATH, 'c');

    if ($handle === false) {
        failMigrate('Не удалось открыть файл-замок: ' . MG_LOCK_PATH);
    }

    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);

        return null;
    }

    return $handle;
}

function runMigrations(string $action): void
{
    printMigrateLine('=== Миграции ===');
    printMigrateLine('База:   ' . DB_PATH);
    printMigrateLine('Режим:  ' . $action);
    printMigrateLine('');

    $pdo = connectMigrateDatabase();

    ensureMigrationsRegistry($pdo);

    $appliedChecksums = loadAppliedMigrations($pdo);
    $files            = collectMigrationFiles();

    if ($files === []) {
        printMigrateLine('В database/migrations/ нет файлов миграций.');

        return;
    }

    $applied = 0;
    $pending = 0;

    foreach ($files as $path) {
        $filename = basename($path);
        $checksum = hash_file('sha256', $path);

        if (isset($appliedChecksums[$filename])) {
            reportAppliedMigration($filename, $checksum, $appliedChecksums[$filename]);
            continue;
        }

        if ($action === 'status') {
            printMigrateLine('[НОВАЯ] ' . $filename, 'pending');
            $pending++;
            continue;
        }

        if ($action === 'baseline') {
            recordMigration($pdo, $filename, $checksum);
            printMigrateLine('[ОТМЕЧЕНА] ' . $filename . ' — записана без выполнения', 'warn');
            $applied++;
            continue;
        }

        try {
            applyMigration($pdo, $path, $checksum);
        } catch (Throwable $e) {
            printMigrateLine('[ОШИБКА] ' . $filename . ' — ' . $e->getMessage(), 'error');
            printMigrateLine('');
            printMigrateLine('Остановлено. Следующие миграции не применялись.', 'error');
            failMigrate('Исправьте миграцию и запустите скрипт заново.');
        }

        printMigrateLine('[OK] ' . $filename, 'ok');
        $applied++;
    }

    printMigrateLine('');
    printMigrateSummary($action, $applied, $pending);
}

function connectMigrateDatabase(): PDO
{
    $databaseDir = dirname(DB_PATH);

    if (!is_dir($databaseDir)) {
        failMigrate('Нет папки базы: ' . $databaseDir);
    }

    if (!is_writable($databaseDir)) {
        failMigrate('Папка базы недоступна на запись: ' . $databaseDir);
    }

    if (!is_file(DB_PATH)) {
        printMigrateLine('Файла базы нет — будет создан пустой: ' . DB_PATH, 'warn');
        printMigrateLine('');
    }

    try {
        $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (Throwable $e) {
        failMigrate('Не удалось подключиться к базе: ' . $e->getMessage());
    }

    // Те же правила, что в app/core/db.php: миграция не должна выполняться
    // с другой целостностью, чем работает приложение.
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    // Сайт может работать во время выкладки: ждём снятия блокировки,
    // а не падаем с «database is locked» посреди цепочки.
    $pdo->exec('PRAGMA busy_timeout = ' . MG_BUSY_TIMEOUT_MS);

    return $pdo;
}

/*
Уже применённый файл: сверяем контрольную сумму. Расхождение означает, что
миграцию отредактировали после применения — на другом сервере она накатится
в новой редакции, здесь останется старая. Это предупреждение, а не ошибка:
остановить выкладку из-за правки в комментарии было бы хуже.
*/
function reportAppliedMigration(string $filename, string $checksum, string $appliedChecksum): void
{
    if ($appliedChecksum !== '' && !hash_equals($appliedChecksum, $checksum)) {
        printMigrateLine('[ИЗМЕНЕНА] ' . $filename . ' — файл правили после применения', 'warn');
        countMigrateWarning(true);

        return;
    }

    printMigrateLine('[уже есть] ' . $filename, 'skip');
}

// Счётчик предупреждений: вызов с true увеличивает, без аргумента — читает.
function countMigrateWarning(bool $increment = false): int
{
    static $warnings = 0;

    if ($increment) {
        $warnings++;
    }

    return $warnings;
}

function printMigrateSummary(string $action, int $applied, int $pending): void
{
    if ($action === 'status') {
        printMigrateLine(
            $pending > 0
                ? 'Готово к применению: ' . $pending . '. Запустите скрипт без --status.'
                : 'Непримененных миграций нет.'
        );
    } elseif ($action === 'baseline') {
        printMigrateLine(
            $applied > 0
                ? 'Отмечено без выполнения: ' . $applied . '. Схема базы должна уже соответствовать этим файлам.'
                : 'Отмечать нечего — все файлы уже записаны.'
        );
    } else {
        printMigrateLine(
            $applied > 0
                ? 'Готово. Применено: ' . $applied . '.'
                : 'Применять нечего — база актуальна.'
        );
    }

    $warnings = countMigrateWarning();

    if ($warnings > 0) {
        printMigrateLine('');
        printMigrateLine('Предупреждений: ' . $warnings . '. Разберитесь до следующей выкладки.', 'warn');
    }
}

// ─── Вывод ───────────────────────────────────────────────────────────────

function startMigrateOutput(): void
{
    if (MG_IS_CLI) {
        return;
    }

    // Весь отчёт копится в буфере: иначе заголовки уходят первой же строкой
    // и при ошибке в середине цепочки уже нельзя отдать 500.
    ob_start();

    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><title>Миграции</title>'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<style>'
        . 'body{font:14px/1.7 ui-monospace,SFMono-Regular,Menlo,monospace;'
        . 'background:#14161a;color:#c9d1d9;padding:2rem 1.25rem;margin:0}'
        . '.ok{color:#6fcf8b}.skip{color:#6e7681}.warn{color:#e3b341}'
        . '.error{color:#f07a7a}.pending{color:#79b8ff}'
        . '</style></head><body>';
}

function printMigrateLine(string $line, string $level = ''): void
{
    if (MG_IS_CLI) {
        echo $line . "\n";

        return;
    }

    echo $level === ''
        ? htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . "<br>\n"
        : '<span class="' . $level . '">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . "</span><br>\n";
}

// Останавливает скрипт с ошибкой. В браузере отдаёт 500, иначе провал
// выкладки не отличить от успеха ни глазом, ни curl-ом.
function failMigrate(string $message, int $statusCode = 500): void
{
    printMigrateLine($message, 'error');

    if (!MG_IS_CLI && !headers_sent()) {
        http_response_code($statusCode);
    }

    finishMigrate(1);
}

function finishMigrate(int $exitCode): void
{
    if (!MG_IS_CLI) {
        echo '</body></html>';
        ob_end_flush();
    }

    exit($exitCode);
}
