<?php

/*
Применение миграций — общие функции для migrate.php и для восстановления
базы из резервной копии (app/services/backups.php). Здесь только работа
с файлами миграций и таблицей schema_migrations: без вывода, без замков
и без выхода из скрипта — это дело вызывающего.

Правила миграций — .docs/app/database-schema.md, «Как менять схему».
*/

function ensureMigrationsRegistry(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            filename   TEXT PRIMARY KEY,
            checksum   TEXT NOT NULL DEFAULT \'\',
            applied_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
        )'
    );
}

// Применённые миграции: имя файла => контрольная сумма на момент применения.
function loadAppliedMigrations(PDO $pdo): array
{
    $applied = [];

    foreach ($pdo->query('SELECT filename, checksum FROM schema_migrations') as $row) {
        $applied[(string)$row['filename']] = (string)$row['checksum'];
    }

    return $applied;
}

// Файлы миграций по порядку имён. Дата в начале имени задаёт порядок.
function collectMigrationFiles(): array
{
    if (!is_dir(MIGRATIONS_DIR)) {
        return [];
    }

    $files = array_merge(
        glob(MIGRATIONS_DIR . '*.sql') ?: [],
        glob(MIGRATIONS_DIR . '*.php') ?: []
    );

    usort($files, static fn(string $a, string $b): int => strcmp(basename($a), basename($b)));

    return $files;
}

function applyMigration(PDO $pdo, string $path, string $checksum): void
{
    $filename      = basename($path);
    $useTransaction = migrationUsesTransaction($path);

    if ($useTransaction) {
        $pdo->beginTransaction();
    }

    try {
        executeMigrationFile($pdo, $path);
        recordMigration($pdo, $filename, $checksum);

        if ($useTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($useTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

function executeMigrationFile(PDO $pdo, string $path): void
{
    if (str_ends_with($path, '.php')) {
        $migration = require $path;

        if (!is_callable($migration)) {
            throw new RuntimeException('файл .php должен возвращать функцию: return function (PDO $pdo): void {…};');
        }

        $migration($pdo);

        return;
    }

    $sql = (string)file_get_contents($path);

    if (trim($sql) === '') {
        throw new RuntimeException('файл пуст');
    }

    // Весь файл целиком: так не ломаются триггеры с BEGIN…END
    // и точки с запятой внутри строковых литералов.
    $pdo->exec($sql);
}

/*
Строка «-- no-transaction» (или «// no-transaction») в начале файла отключает
транзакцию. Нужна для PRAGMA foreign_keys, VACUUM и перестроения таблицы —
внутри транзакции они молча не работают.
*/
function migrationUsesTransaction(string $path): bool
{
    $head = (string)file_get_contents($path, false, null, 0, 1000);

    return preg_match('/^\s*(--|\/\/|#)\s*no-transaction\s*$/m', $head) !== 1;
}

function recordMigration(PDO $pdo, string $filename, string $checksum): void
{
    $stmt = $pdo->prepare('INSERT INTO schema_migrations (filename, checksum) VALUES (:filename, :checksum)');
    $stmt->execute([':filename' => $filename, ':checksum' => $checksum]);
}
