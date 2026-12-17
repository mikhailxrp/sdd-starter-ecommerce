<?php

/*
Одно подключение на запрос. Хранится в статической ячейке, а не в static
внутри getDB(): так его можно закрыть — closeDB() нужен восстановлению
из резервной копии, которое подменяет файл базы.
*/
function &dbConnectionSlot(): ?PDO
{
    static $pdo = null;

    return $pdo;
}

function getDB(): PDO
{
    $pdo = &dbConnectionSlot();

    if ($pdo !== null) {
        return $pdo;
    }

    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    assertSchemaIsUpToDate($pdo);

    return $pdo;
}

/*
Закрыть подключение запроса. Следующий getDB() откроет базу заново.
Объекты PDO, сохранённые в чужих переменных, продолжат держать файл —
поэтому вызывающий не должен хранить getDB() дольше одной функции.
*/
function closeDB(): void
{
    $pdo = &dbConnectionSlot();
    $pdo = null;
}

/*
Приложение не создаёт и не правит схему — этим занимается migrate.php.
Здесь только проверка: все ли файлы из database/migrations/ записаны
в schema_migrations.

Без неё код после выкладки работал бы на старой схеме и падал бы где
придётся — «no such column» в случайном контроллере вместо одного внятного
сообщения. Стоит это один glob() и один запрос на запрос к сайту.
*/
function assertSchemaIsUpToDate(PDO $pdo): void
{
    $pending = findPendingMigrations($pdo);

    if ($pending === []) {
        return;
    }

    throw new RuntimeException(
        'Схема базы устарела: не применены миграции ' . implode(', ', $pending)
        . '. Запустите php migrate.php (или /migrate.php?key=КЛЮЧ на сервере).'
    );
}

// Имена файлов миграций, которых нет в schema_migrations.
function findPendingMigrations(PDO $pdo): array
{
    if (!is_dir(MIGRATIONS_DIR)) {
        return [];
    }

    $files = array_merge(
        glob(MIGRATIONS_DIR . '*.sql') ?: [],
        glob(MIGRATIONS_DIR . '*.php') ?: []
    );

    if ($files === []) {
        return [];
    }

    $applied = [];

    // Таблицы нет — база ещё ни разу не мигрировала, применять нужно всё.
    try {
        foreach ($pdo->query('SELECT filename FROM schema_migrations') as $row) {
            $applied[(string)$row['filename']] = true;
        }
    } catch (PDOException $e) {
        $applied = [];
    }

    $pending = [];

    foreach ($files as $path) {
        $filename = basename($path);

        if (!isset($applied[$filename])) {
            $pending[] = $filename;
        }
    }

    sort($pending);

    return $pending;
}
