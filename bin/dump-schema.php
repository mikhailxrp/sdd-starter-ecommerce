<?php

/*
Выгрузка фактической структуры базы в database/schema.sql: php bin/dump-schema.php

Файл-результат машинный и миграцией не является. Источник схемы —
database/migrations/, а этот дамп нужен, чтобы видеть текущее состояние
целиком, не проигрывая всю цепочку миграций: так читает схему и агент,
и человек в code review.

Запускается вручную и командой релиза /release-template.

Отступы и кавычки вокруг имён таблиц нормализуются. SQLite хранит текст
CREATE TABLE ровно таким, каким он был выполнен, поэтому дамп без
нормализации повторяет форматирование миграции, которой таблицу создали,
и ALTER TABLE RENAME, который её переименовывал.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/app.php';

if (is_file(ROOT . 'config/local.php')) {
    require ROOT . 'config/local.php';
}

require ROOT . 'config/database.php';

$pdo = new PDO('sqlite:' . DB_PATH, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$objects = $pdo->query(
    "SELECT type, name, tbl_name, sql FROM sqlite_master
     WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%'
     ORDER BY tbl_name, CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 ELSE 2 END, name"
)->fetchAll();

$dump = "-- Фактическая структура базы database/database.sqlite.\n"
    . "--\n"
    . "-- Файл машинный: его выгружает php bin/dump-schema.php.\n"
    . "-- Руками не правится и миграцией не является — схему меняют\n"
    . "-- только файлы из database/migrations/.\n"
    . "--\n"
    . "-- Описание таблиц и смысл колонок — .docs/app/database-schema.md\n\n";

foreach ($objects as $object) {
    $dump .= normalizeSchemaStatement((string)$object['sql']) . ";\n\n";
}

file_put_contents(ROOT . 'database/schema.sql', $dump);

echo 'Выгружено объектов: ' . count($objects) . "\n";
echo 'Файл: database/schema.sql' . "\n";

/*
Приводит выражение к единому виду: 4 пробела на уровень вложенности,
имя таблицы без кавычек.
*/
function normalizeSchemaStatement(string $sql): string
{
    $lines      = preg_split('/\R/', trim($sql));
    $normalized = [];

    foreach ($lines as $index => $line) {
        $line = rtrim($line);

        if ($index === 0) {
            $normalized[] = preg_replace('/^(CREATE\s+(?:UNIQUE\s+)?(?:TABLE|INDEX|VIEW|TRIGGER)\s+)"([^"]+)"/i', '$1$2', $line);
            continue;
        }

        $trimmed = ltrim($line);

        if ($trimmed === '') {
            continue;
        }

        // Закрывающая скобка выражения — на нулевом уровне, остальное внутри.
        $normalized[] = ($trimmed === ')' ? '' : '    ') . $trimmed;
    }

    return implode("\n", $normalized);
}
