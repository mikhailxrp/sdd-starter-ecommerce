<?php

/*
Резервные копии: база и загруженные файлы одним ZIP-архивом.
Настройки — config/backups.php, описание модуля — .docs/modules/backups.md.

Архив:
    manifest.json      — метка формата, дата, кто создал, применённые миграции;
    database.sqlite    — слепок базы (VACUUM INTO — согласованный даже под WAL);
    uploads/…          — содержимое папки загрузок без служебных файлов.

Восстановление никогда не идёт «по месту»: архив сначала распаковывается
во временную папку и проверяется целиком, база доводится миграциями
до текущей схемы, снимается страховочная копия текущего состояния —
и только потом подменяются папка загрузок и файл базы. Ошибка на любом
шаге до подмены не меняет ничего.

Имена архивов из запроса в путь не подставляются: файл ищется в списке
папки (findBackup), а имя сверяется с белым шаблоном.
*/

require_once ROOT . 'app/core/migrations.php';

const BACKUP_KIND_LABELS = [
    'backup'         => 'Создана вручную',
    'before-restore' => 'Перед восстановлением',
    'uploaded'       => 'Загружена',
    'other'          => 'Добавлена на сервер',
];

// Шаблон имени файла копии: без пути, без точки в начале, только .zip.
const BACKUP_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,150}\.zip$/';

// Сегмент пути внутри uploads/ в архиве: без «..», скрытых файлов и экзотики.
const BACKUP_PATH_SEGMENT_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9._-]{0,200}$/';

const BACKUP_MANIFEST_MAX_BYTES = 1024 * 1024;

/*
Части имени, которые веб-сервер может принять за скрипт. Отклоняются
в любом месте имени: на Apache с AddHandler «shell.php.webp» исполнится
как PHP, хотя оканчивается на .webp.
*/
const BACKUP_SCRIPT_NAME_PARTS = '/^(php\d?|phtml|phar|pht|pl|py|cgi|sh|shtml|asp|aspx|jsp|htaccess)$/i';

// ─── Доступность ─────────────────────────────────────────────────────────

/*
Почему раздел не может работать, или '' — может.
*/
function backupUnavailableReason(): string
{
    if (!class_exists('ZipArchive')) {
        return 'На сервере нет расширения PHP zip — без него архив не собрать и не открыть. '
            . 'Подробности — раздел «Сервер».';
    }

    if (!ensureBackupDir()) {
        return 'Папка storage/backups недоступна на запись — проверьте права (server-check.php).';
    }

    return '';
}

/*
Папка копий с защитой от веба. .htaccess создаётся, даже если папку
сделали руками: корневое правило storage/ работает только с mod_rewrite.
*/
function ensureBackupDir(): bool
{
    if (!is_dir(BACKUP_DIR) && !@mkdir(BACKUP_DIR, 0775, true) && !is_dir(BACKUP_DIR)) {
        return false;
    }

    $htaccess = BACKUP_DIR . '.htaccess';

    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "# Резервные копии отдаются только через админку.\nRequire all denied\n");
    }

    return is_writable(BACKUP_DIR);
}

// ─── Список ──────────────────────────────────────────────────────────────

function isBackupNameSafe(string $name): bool
{
    return preg_match(BACKUP_NAME_PATTERN, $name) === 1 && !str_contains($name, '..');
}

/*
Копии из папки, новые сверху. Каждая: name, kind, kind_label, bytes,
created_at (UTC, Y-m-d H:i:s), manifest (массив или null — архив не наш
или повреждён).
*/
function listBackups(): array
{
    if (!is_dir(BACKUP_DIR)) {
        return [];
    }

    $backups = [];

    foreach (scandir(BACKUP_DIR) ?: [] as $name) {
        $path = BACKUP_DIR . $name;

        if (!isBackupNameSafe($name) || is_link($path) || !is_file($path)) {
            continue;
        }

        $manifest = readBackupManifest($path);
        $kind     = backupKindFromName($name);

        $backups[] = [
            'name'       => $name,
            'kind'       => $kind,
            'kind_label' => BACKUP_KIND_LABELS[$kind],
            'bytes'      => (int)filesize($path),
            'created_at' => $manifest['created_at'] ?? gmdate('Y-m-d H:i:s', (int)filemtime($path)),
            'manifest'   => $manifest,
        ];
    }

    usort($backups, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

    return $backups;
}

/*
Копия по имени из запроса. Имя не склеивается с путём напрямую:
сначала белый шаблон, потом поиск среди реально лежащих файлов.
*/
function findBackup(string $name): ?array
{
    if (!isBackupNameSafe($name)) {
        return null;
    }

    foreach (listBackups() as $backup) {
        if ($backup['name'] === $name) {
            $backup['path'] = BACKUP_DIR . $backup['name'];
            return $backup;
        }
    }

    return null;
}

function backupKindFromName(string $name): string
{
    foreach (['before-restore', 'backup', 'uploaded'] as $kind) {
        if (str_starts_with($name, $kind . '-')) {
            return $kind;
        }
    }

    return 'other';
}

function readBackupManifest(string $path): ?array
{
    if (!class_exists('ZipArchive')) {
        return null;
    }

    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::RDONLY) !== true) {
        return null;
    }

    $stat = $zip->statName('manifest.json');
    $json = ($stat !== false && $stat['size'] <= BACKUP_MANIFEST_MAX_BYTES) ? $zip->getFromName('manifest.json') : false;
    $zip->close();

    return is_string($json) ? parseBackupManifest($json) : null;
}

function parseBackupManifest(string $json): ?array
{
    $manifest = json_decode($json, true);

    if (!is_array($manifest)
        || ($manifest['format'] ?? '') !== BACKUP_FORMAT
        || (int)($manifest['version'] ?? 0) !== BACKUP_FORMAT_VERSION) {
        return null;
    }

    return [
        'created_at'   => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)($manifest['created_at'] ?? '')) ? (string)$manifest['created_at'] : '',
        'created_by'   => (string)($manifest['created_by'] ?? ''),
        'app_name'     => (string)($manifest['app_name'] ?? ''),
        'migrations'   => array_values(array_filter((array)($manifest['migrations'] ?? []), 'is_string')),
        'files_count'  => (int)($manifest['files_count'] ?? 0),
        'files_bytes'  => (int)($manifest['files_bytes'] ?? 0),
        'database_bytes' => (int)($manifest['database_bytes'] ?? 0),
    ];
}

/*
Схема копии против кода — по списку миграций из manifest (без распаковки).
pending — миграции, которые применятся при восстановлении;
unknown — миграции, которых нет в коде (копия от более новой версии).
*/
function compareBackupSchema(array $manifest): array
{
    $known = array_map('basename', collectMigrationFiles());

    return [
        'pending' => array_values(array_diff($known, $manifest['migrations'])),
        'unknown' => array_values(array_diff($manifest['migrations'], $known)),
    ];
}

function getBackupsTotalBytes(array $backups): int
{
    return array_sum(array_column($backups, 'bytes'));
}

function getBackupFreeSpace(): ?int
{
    $free = is_dir(BACKUP_DIR) ? @disk_free_space(BACKUP_DIR) : false;

    return $free === false ? null : (int)$free;
}

// ─── Создание ────────────────────────────────────────────────────────────

/*
Новая копия текущего состояния. $kind — 'backup' (вручную)
или 'before-restore' (страховка перед восстановлением).
Возвращает ['ok' => bool, 'name' => имя файла, 'error' => текст].
*/
function createBackup(string $kind, string $createdBy): array
{
    $reason = backupUnavailableReason();

    if ($reason !== '') {
        return ['ok' => false, 'name' => '', 'error' => $reason];
    }

    $lock = acquireBackupLock();

    if ($lock === null) {
        return ['ok' => false, 'name' => '', 'error' => 'Уже идёт создание или восстановление копии — дождитесь окончания'];
    }

    try {
        return createBackupLocked($kind, $createdBy);
    } finally {
        releaseBackupLock($lock);
    }
}

function createBackupLocked(string $kind, string $createdBy): array
{
    @set_time_limit(0);

    $uploads  = collectUploadsForBackup();
    $dbBytes  = is_file(DB_PATH) ? (int)filesize(DB_PATH) : 0;
    $needed   = (int)(($dbBytes * 2 + $uploads['bytes']) * 1.1) + 20 * 1024 * 1024;
    $free     = getBackupFreeSpace();

    if ($free !== null && $free < $needed) {
        return ['ok' => false, 'name' => '', 'error' => 'Мало места на диске: нужно около '
            . formatFileSize($needed) . ', свободно ' . formatFileSize($free)];
    }

    $snapshot = BACKUP_TEMP_DIR . 'backup-db-' . bin2hex(random_bytes(6)) . '.sqlite';
    $name     = $kind . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
    $partPath = BACKUP_DIR . $name . '.part';

    try {
        snapshotDatabase($snapshot);

        $manifest = [
            'format'         => BACKUP_FORMAT,
            'version'        => BACKUP_FORMAT_VERSION,
            'created_at'     => gmdate('Y-m-d H:i:s'),
            'created_by'     => $createdBy,
            'app_name'       => APP_NAME,
            'migrations'     => readAppliedMigrationNames($snapshot),
            'files_count'    => count($uploads['files']),
            'files_bytes'    => $uploads['bytes'],
            'database_bytes' => (int)filesize($snapshot),
        ];

        $zip = new ZipArchive();

        if ($zip->open($partPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('не удалось создать файл архива');
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFile($snapshot, 'database.sqlite');

        foreach ($uploads['files'] as $relative) {
            $entry = 'uploads/' . $relative;
            $zip->addFile(ROOT . $entry, $entry);

            // Картинки уже сжаты — повторное сжатие тратит время и ничего не даёт.
            $zip->setCompressionName($entry, ZipArchive::CM_STORE);
        }

        if (!$zip->close()) {
            throw new RuntimeException('архив не записался — проверьте место на диске');
        }

        if (!rename($partPath, BACKUP_DIR . $name)) {
            throw new RuntimeException('не удалось сохранить архив в storage/backups');
        }

        @chmod(BACKUP_DIR . $name, 0640);
    } catch (Throwable $exception) {
        @unlink($partPath);
        app_write_error_log('backup', $exception->getMessage(), $exception->getFile(), $exception->getLine());

        return ['ok' => false, 'name' => '', 'error' => 'Копия не создана: ' . $exception->getMessage()];
    } finally {
        @unlink($snapshot);
    }

    return ['ok' => true, 'name' => $name, 'error' => ''];
}

/*
Согласованный слепок базы. VACUUM INTO (SQLite 3.27+) пишет копию
средствами самой SQLite — с учётом WAL и без остановки сайта.
На старой SQLite — сброс журнала в основной файл и копирование.
*/
function snapshotDatabase(string $target): void
{
    $pdo = getDB();

    if (version_compare((string)$pdo->query('SELECT sqlite_version()')->fetchColumn(), '3.27.0', '>=')) {
        $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
        return;
    }

    $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');

    if (!copy(DB_PATH, $target)) {
        throw new RuntimeException('не удалось скопировать файл базы');
    }
}

/*
Файлы папки загрузок для архива: относительные пути от uploads/.
Скрытые и служебные файлы (.htaccess, .gitkeep, .DS_Store) и симлинки
не берутся.
*/
function collectUploadsForBackup(): array
{
    $root   = ROOT . 'uploads/';
    $result = ['files' => [], 'bytes' => 0];

    if (!is_dir($root)) {
        return $result;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $file): bool => !str_starts_with($file->getFilename(), '.') && !$file->isLink()
        )
    );

    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }

        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));

        if (!isBackupUploadPathAllowed($relative)) {
            continue;
        }

        $result['files'][] = $relative;
        $result['bytes'] += $file->getSize();
    }

    sort($result['files']);

    return $result;
}

function readAppliedMigrationNames(string $databasePath): array
{
    $pdo = openUntrustedDatabase($databasePath);

    try {
        return array_map('strval', $pdo->query('SELECT filename FROM schema_migrations ORDER BY filename')->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $exception) {
        return [];
    }
}

// ─── Проверка архива ─────────────────────────────────────────────────────

/*
Путь файла внутри uploads/: каждый сегмент — по белому шаблону,
расширение — из BACKUP_UPLOAD_EXTENSIONS.
*/
function isBackupUploadPathAllowed(string $relative): bool
{
    $segments = explode('/', $relative);

    foreach ($segments as $segment) {
        if (preg_match(BACKUP_PATH_SEGMENT_PATTERN, $segment) !== 1 || $segment === '..') {
            return false;
        }
    }

    $parts = explode('.', end($segments));
    array_shift($parts);

    foreach ($parts as $part) {
        if (preg_match(BACKUP_SCRIPT_NAME_PARTS, $part) === 1) {
            return false;
        }
    }

    $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

    return in_array($extension, BACKUP_UPLOAD_EXTENSIONS, true);
}

/*
Структура архива без распаковки. Отклоняется всё, что не похоже
на копию этого сайта: чужие файлы в корне, симлинки, «..» и скрытые
файлы в путях, скрипты в uploads/, дубли имён, слишком много записей
или байт.

Возвращает ['ok', 'error', 'manifest', 'uploads' => [индекс => путь от uploads/],
'database_index'].
*/
function inspectBackupArchive(ZipArchive $zip): array
{
    $fail = static fn(string $error): array => ['ok' => false, 'error' => $error, 'manifest' => null, 'uploads' => [], 'database_index' => -1];

    if ($zip->numFiles > BACKUP_MAX_ENTRIES) {
        return $fail('В архиве больше ' . BACKUP_MAX_ENTRIES . ' файлов — это не резервная копия сайта или она слишком велика');
    }

    $seen          = [];
    $uploads       = [];
    $manifestIndex = -1;
    $databaseIndex = -1;
    $declared      = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $name = is_array($stat) ? (string)$stat['name'] : '';

        if ($name === '' || isset($seen[$name])) {
            return $fail('В архиве повторяются или пусты имена файлов');
        }

        $seen[$name] = true;

        if (zipEntryIsSymlink($zip, $i)) {
            return $fail('В архиве есть символическая ссылка (' . $name . ') — такие архивы не принимаются');
        }

        $declared += (int)$stat['size'];

        if ($declared > BACKUP_MAX_UNPACKED_BYTES) {
            return $fail('Распакованный архив больше ' . formatFileSize(BACKUP_MAX_UNPACKED_BYTES));
        }

        if ($name === 'manifest.json') {
            $manifestIndex = $i;
            continue;
        }

        if ($name === 'database.sqlite') {
            $databaseIndex = $i;
            continue;
        }

        if ($name === 'uploads/') {
            continue;
        }

        if (!str_starts_with($name, 'uploads/')) {
            return $fail('Лишний файл в архиве: ' . $name);
        }

        $relative = substr($name, strlen('uploads/'));

        // Запись-папка: проверяем сегменты, распаковывать нечего.
        if (str_ends_with($relative, '/')) {
            foreach (explode('/', rtrim($relative, '/')) as $segment) {
                if (preg_match(BACKUP_PATH_SEGMENT_PATTERN, $segment) !== 1) {
                    return $fail('Недопустимая папка в архиве: ' . $name);
                }
            }
            continue;
        }

        if (!isBackupUploadPathAllowed($relative)) {
            return $fail('Недопустимый файл в uploads/: ' . $name . '. Разрешены только '
                . implode(', ', BACKUP_UPLOAD_EXTENSIONS) . ', без скрытых файлов, «..» в пути и частей вроде .php в имени');
        }

        $uploads[$i] = $relative;
    }

    if ($manifestIndex === -1 || $databaseIndex === -1) {
        return $fail('В архиве нет manifest.json или database.sqlite — это не резервная копия сайта');
    }

    $manifestStat = $zip->statIndex($manifestIndex);
    $manifest     = ((int)$manifestStat['size'] <= BACKUP_MANIFEST_MAX_BYTES) ? $zip->getFromIndex($manifestIndex) : false;
    $manifest     = is_string($manifest) ? parseBackupManifest($manifest) : null;

    if ($manifest === null) {
        return $fail('manifest.json не распознан: архив создан не этим сайтом или другой версией формата');
    }

    return ['ok' => true, 'error' => '', 'manifest' => $manifest, 'uploads' => $uploads, 'database_index' => $databaseIndex];
}

function zipEntryIsSymlink(ZipArchive $zip, int $index): bool
{
    $opsys = 0;
    $attr  = 0;

    if (!$zip->getExternalAttributesIndex($index, $opsys, $attr)) {
        return false;
    }

    // Unix-права лежат в старших 16 битах; 0120000 — тип «символическая ссылка».
    return $opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000);
}

/*
Распаковка одной записи потоком с подсчётом байт. Заголовкам архива
не верим: если данных больше заявленного или общий бюджет исчерпан —
ошибка. Так zip-бомба не заполнит диск.
$target === '' — только прочитать и посчитать, ничего не записывая.
*/
function extractBackupEntry(ZipArchive $zip, int $index, string $target, int &$budget): void
{
    $stat   = $zip->statIndex($index);
    $stream = $zip->getStream((string)$stat['name']);

    if ($stream === false) {
        throw new RuntimeException('не читается запись ' . $stat['name']);
    }

    $out = null;

    if ($target !== '') {
        $dir = dirname($target);

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            fclose($stream);
            throw new RuntimeException('не создаётся папка для ' . $stat['name']);
        }

        $out = fopen($target, 'xb');

        if ($out === false) {
            fclose($stream);
            throw new RuntimeException('не создаётся файл ' . $stat['name']);
        }
    }

    $written = 0;

    try {
        while (!feof($stream)) {
            $chunk = fread($stream, 1024 * 1024);

            if ($chunk === false) {
                throw new RuntimeException('ошибка чтения ' . $stat['name']);
            }

            $written += strlen($chunk);
            $budget  -= strlen($chunk);

            if ($written > (int)$stat['size'] || $budget < 0) {
                throw new RuntimeException('запись ' . $stat['name'] . ' больше заявленного размера');
            }

            if ($out !== null) {
                fwrite($out, $chunk);
            }
        }
    } finally {
        fclose($stream);

        if ($out !== null) {
            fclose($out);
        }
    }

    if ($written !== (int)$stat['size']) {
        throw new RuntimeException('запись ' . $stat['name'] . ' повреждена');
    }
}

/*
База из архива открывается как недоверенная: без доверия к схеме
(функции из представлений и триггеров не вызываются) и с проверкой
ячеек при чтении.
*/
function openUntrustedDatabase(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA trusted_schema = OFF');
    $pdo->exec('PRAGMA cell_size_check = ON');

    return $pdo;
}

/*
Проверка базы из архива. Возвращает ['ok', 'error', 'pending' => [миграции,
которых в копии нет]].

Отказ, если: файл не SQLite; integrity_check не ok; нет таблиц users
и schema_migrations; нет ни одного админа (после восстановления войти
было бы некому); в копии есть миграции, которых нет в коде (копия
от более новой версии сайта — код с её схемой работать не умеет).
*/
function validateBackupDatabase(string $path): array
{
    $fail = static fn(string $error): array => ['ok' => false, 'error' => $error, 'pending' => []];

    $header = (string)@file_get_contents($path, false, null, 0, 16);

    if ($header !== "SQLite format 3\0") {
        return $fail('database.sqlite в архиве — не база SQLite');
    }

    try {
        $pdo = openUntrustedDatabase($path);

        if ((string)$pdo->query('PRAGMA integrity_check(1)')->fetchColumn() !== 'ok') {
            return $fail('База в архиве повреждена (integrity_check)');
        }

        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);

        foreach (['users', 'schema_migrations'] as $table) {
            if (!in_array($table, $tables, true)) {
                return $fail('В базе из архива нет таблицы ' . $table . ' — это база не этого сайта');
            }
        }

        if ((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() === 0) {
            return $fail('В базе из архива нет ни одного администратора — после восстановления войти было бы некому');
        }

        $applied = $pdo->query('SELECT filename FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $exception) {
        return $fail('База в архиве не читается: ' . $exception->getMessage());
    } finally {
        $pdo = null;
    }

    $known   = array_map('basename', collectMigrationFiles());
    $unknown = array_diff($applied, $known);

    if ($unknown !== []) {
        return $fail('Копия сделана более новой версией сайта: в ней есть миграции, которых нет в коде ('
            . implode(', ', array_slice($unknown, 0, 3)) . '). Сначала обновите код сайта.');
    }

    return ['ok' => true, 'error' => '', 'pending' => array_values(array_diff($known, $applied))];
}

/*
Довести базу из старой копии до текущей схемы — теми же функциями,
что и migrate.php. Выполняется на распакованной копии до подмены.
*/
function migrateRestoredDatabase(string $path): void
{
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $applied = loadAppliedMigrations($pdo);

    foreach (collectMigrationFiles() as $file) {
        if (!isset($applied[basename($file)])) {
            applyMigration($pdo, $file, hash_file('sha256', $file));
        }
    }

    $pdo = null;
}

// ─── Загрузка готовой копии ──────────────────────────────────────────────

/*
Архив из формы: проверяется целиком (структура, manifest, база)
и только после этого встаёт в список копий. Восстановление — отдельным
действием.
*/
function importUploadedBackup(array $uploadedFile): array
{
    $reason = backupUnavailableReason();

    if ($reason !== '') {
        return ['ok' => false, 'name' => '', 'error' => $reason];
    }

    @set_time_limit(0);

    $workDir = '';

    try {
        $workDir  = createBackupWorkDir('import');
        $tempPath = $workDir . 'upload.zip';

        if (!move_uploaded_file($uploadedFile['tmp_name'], $tempPath)) {
            throw new RuntimeException('Не удалось принять файл');
        }

        $check = checkBackupArchiveFile($tempPath, $workDir);

        if (!$check['ok']) {
            throw new RuntimeException($check['error']);
        }

        $name = 'uploaded-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';

        if (!rename($tempPath, BACKUP_DIR . $name)) {
            throw new RuntimeException('Не удалось сохранить архив в storage/backups');
        }

        @chmod(BACKUP_DIR . $name, 0640);

        return ['ok' => true, 'name' => $name, 'error' => ''];
    } catch (Throwable $exception) {
        return ['ok' => false, 'name' => '', 'error' => $exception->getMessage()];
    } finally {
        if ($workDir !== '') {
            removeBackupDirectory($workDir);
        }
    }
}

/*
Полная проверка файла архива: структура, manifest и база (распаковывается
во $workDir). Возвращает ['ok', 'error', 'manifest', 'pending'].
*/
function checkBackupArchiveFile(string $path, string $workDir): array
{
    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
        return ['ok' => false, 'error' => 'Файл не открывается как ZIP-архив или повреждён', 'manifest' => null, 'pending' => []];
    }

    try {
        $inspect = inspectBackupArchive($zip);

        if (!$inspect['ok']) {
            return ['ok' => false, 'error' => $inspect['error'], 'manifest' => null, 'pending' => []];
        }

        $budget = BACKUP_MAX_UNPACKED_BYTES;
        extractBackupEntry($zip, $inspect['database_index'], $workDir . 'database.sqlite', $budget);

        // Загрузки не распаковываются, но вычитываются целиком: битый
        // или лживый архив отклоняется сейчас, а не при восстановлении.
        foreach (array_keys($inspect['uploads']) as $index) {
            extractBackupEntry($zip, $index, '', $budget);
        }
    } catch (Throwable $exception) {
        return ['ok' => false, 'error' => 'Архив не распаковывается: ' . $exception->getMessage(), 'manifest' => null, 'pending' => []];
    } finally {
        $zip->close();
    }

    $database = validateBackupDatabase($workDir . 'database.sqlite');

    return [
        'ok'       => $database['ok'],
        'error'    => $database['error'],
        'manifest' => $inspect['manifest'],
        'pending'  => $database['pending'],
    ];
}

// ─── Восстановление ──────────────────────────────────────────────────────

/*
Восстановить сайт из копии $name. Порядок:
  1. распаковать и проверить всё во временной папке;
  2. довести базу миграциями до текущей схемы;
  3. снять страховочную копию текущего состояния — без неё не продолжаем;
  4. подменить содержимое uploads/ (старое отложить);
  5. подменить файл базы атомарным rename;
  6. убрать отложенное.
Ошибка на шагах 1–3 ничего не меняет; на 5 — uploads/ возвращается.

Возвращает ['ok', 'error', 'safety' => имя страховочной копии].
*/
function restoreBackup(string $name, string $restoredBy): array
{
    $reason = backupUnavailableReason();

    if ($reason !== '') {
        return ['ok' => false, 'error' => $reason, 'safety' => ''];
    }

    $backup = findBackup($name);

    if ($backup === null) {
        return ['ok' => false, 'error' => 'Копия не найдена', 'safety' => ''];
    }

    $lock = acquireBackupLock();

    if ($lock === null) {
        return ['ok' => false, 'error' => 'Уже идёт создание или восстановление копии — дождитесь окончания', 'safety' => ''];
    }

    @set_time_limit(0);
    ignore_user_abort(true);

    $workDir = '';

    try {
        $workDir = createBackupWorkDir('restore');

        prepareRestore($backup['path'], $workDir);

        $safety = createBackupLocked('before-restore', $restoredBy);

        if (!$safety['ok']) {
            throw new RuntimeException('Страховочная копия не создана, восстановление отменено. ' . $safety['error']);
        }

        swapUploads($workDir);

        try {
            swapDatabase($workDir . 'database.sqlite');
        } catch (Throwable $exception) {
            rollbackUploads($workDir);
            throw $exception;
        }

        return ['ok' => true, 'error' => '', 'safety' => $safety['name']];
    } catch (Throwable $exception) {
        app_write_error_log('backup-restore', $exception->getMessage(), $exception->getFile(), $exception->getLine());

        return ['ok' => false, 'error' => $exception->getMessage(), 'safety' => $safety['name'] ?? ''];
    } finally {
        if ($workDir !== '') {
            removeBackupDirectory($workDir);
        }

        releaseBackupLock($lock);
    }
}

/*
Шаги 1–2: распаковка и проверка. На выходе в $workDir:
database.sqlite (уже с текущей схемой) и uploads/ с файлами копии.
*/
function prepareRestore(string $archivePath, string $workDir): void
{
    $zip = new ZipArchive();

    if ($zip->open($archivePath, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('Архив не открывается или повреждён');
    }

    try {
        $inspect = inspectBackupArchive($zip);

        if (!$inspect['ok']) {
            throw new RuntimeException($inspect['error']);
        }

        $budget = BACKUP_MAX_UNPACKED_BYTES;
        extractBackupEntry($zip, $inspect['database_index'], $workDir . 'database.sqlite', $budget);

        if (!@mkdir($workDir . 'uploads', 0775)) {
            throw new RuntimeException('Не создаётся временная папка загрузок');
        }

        foreach ($inspect['uploads'] as $index => $relative) {
            extractBackupEntry($zip, $index, $workDir . 'uploads/' . $relative, $budget);
        }
    } finally {
        $zip->close();
    }

    $database = validateBackupDatabase($workDir . 'database.sqlite');

    if (!$database['ok']) {
        throw new RuntimeException($database['error']);
    }

    if ($database['pending'] !== []) {
        try {
            migrateRestoredDatabase($workDir . 'database.sqlite');
        } catch (Throwable $exception) {
            throw new RuntimeException('Базу из копии не удалось довести до текущей схемы: ' . $exception->getMessage());
        }
    }
}

/*
Шаг 4. Содержимое uploads/ (кроме скрытых файлов — .htaccess и .gitkeep
остаются от текущей версии кода) уходит в $workDir/uploads-old, на его место —
файлы копии. Папка uploads/ остаётся той же: права и защита на месте.
*/
function swapUploads(string $workDir): void
{
    $live = ROOT . 'uploads/';
    $old  = $workDir . 'uploads-old/';

    if (!@mkdir($old, 0775)) {
        throw new RuntimeException('Не создаётся папка для текущих загрузок');
    }

    foreach (listUploadsTopLevel($live) as $entry) {
        if (!rename($live . $entry, $old . $entry)) {
            rollbackUploads($workDir);
            throw new RuntimeException('Не удалось отложить uploads/' . $entry . ' — восстановление отменено');
        }
    }

    foreach (listUploadsTopLevel($workDir . 'uploads/') as $entry) {
        if (!rename($workDir . 'uploads/' . $entry, $live . $entry)) {
            rollbackUploads($workDir);
            throw new RuntimeException('Не удалось перенести uploads/' . $entry . ' — восстановление отменено');
        }
    }
}

/*
Вернуть uploads/ как было: убрать то, что успели перенести из копии,
и вернуть отложенное.
*/
function rollbackUploads(string $workDir): void
{
    $live = ROOT . 'uploads/';
    $old  = $workDir . 'uploads-old/';

    if (!is_dir($old)) {
        return;
    }

    foreach (listUploadsTopLevel($live) as $entry) {
        if (file_exists($old . $entry)) {
            continue;
        }

        removeBackupPath($live . $entry);
    }

    foreach (listUploadsTopLevel($old) as $entry) {
        if (!file_exists($live . $entry)) {
            @rename($old . $entry, $live . $entry);
        }
    }
}

function listUploadsTopLevel(string $dir): array
{
    $entries = [];

    foreach (scandir($dir) ?: [] as $entry) {
        // Скрытые файлы (.htaccess, .gitkeep) — от текущей версии кода, в копию
        // не входят и при восстановлении остаются на месте.
        if (str_starts_with($entry, '.')) {
            continue;
        }

        $entries[] = $entry;
    }

    return $entries;
}

/*
Шаг 5. Новый файл кладётся рядом с базой и переименовывается поверх:
rename в пределах одной папки атомарен, частично записанной базы
не бывает. Журнал WAL старой базы перед этим сбрасывается в файл,
а после — удаляется: чужой журнал испортил бы новую базу.
*/
function swapDatabase(string $restoredPath): void
{
    $staged = dirname(DB_PATH) . '/.restore-' . bin2hex(random_bytes(6)) . '.sqlite';

    if (!copy($restoredPath, $staged)) {
        throw new RuntimeException('Не удалось подготовить файл базы — восстановление отменено');
    }

    try {
        getDB()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    } catch (Throwable $exception) {
        // Текущая база может быть сломана — это не мешает её заменить.
    }

    closeDB();

    if (!rename($staged, DB_PATH)) {
        @unlink($staged);
        throw new RuntimeException('Не удалось заменить файл базы — восстановление отменено');
    }

    foreach (['-wal', '-shm', '-journal'] as $suffix) {
        if (is_file(DB_PATH . $suffix)) {
            @unlink(DB_PATH . $suffix);
        }
    }
}

// ─── Удаление ────────────────────────────────────────────────────────────

function deleteBackup(string $name): bool
{
    $backup = findBackup($name);

    return $backup !== null && @unlink($backup['path']);
}

// ─── Служебное ───────────────────────────────────────────────────────────

/*
Замок от параллельных операций: две вкладки не должны одновременно
собирать копию и восстанавливать. Дескриптор держит замок до release.
*/
function acquireBackupLock()
{
    $handle = @fopen(BACKUP_LOCK_PATH, 'c');

    if ($handle === false) {
        return null;
    }

    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        return null;
    }

    return $handle;
}

function releaseBackupLock($handle): void
{
    flock($handle, LOCK_UN);
    fclose($handle);
}

function createBackupWorkDir(string $purpose): string
{
    $dir = BACKUP_TEMP_DIR . 'backup-' . $purpose . '-' . bin2hex(random_bytes(6)) . '/';

    if (!@mkdir($dir, 0700, true)) {
        throw new RuntimeException('Не создаётся временная папка в storage/temp');
    }

    return $dir;
}

/*
Удаление папки целиком. Симлинки удаляются как ссылки, по ним не ходим.
Работает только внутри storage/temp и uploads/ — защита от ошибки в пути.
*/
function removeBackupDirectory(string $dir): void
{
    removeBackupPath(rtrim($dir, '/'));
}

function removeBackupPath(string $path): void
{
    $allowed = [realpath(BACKUP_TEMP_DIR), realpath(ROOT . 'uploads')];
    $parent  = realpath(dirname($path));

    $inside = false;

    foreach ($allowed as $base) {
        if ($base !== false && $parent !== false && ($parent === $base || str_starts_with($parent, $base . DIRECTORY_SEPARATOR))) {
            $inside = true;
        }
    }

    if (!$inside) {
        return;
    }

    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }

    if (!is_dir($path)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }

    @rmdir($path);
}
