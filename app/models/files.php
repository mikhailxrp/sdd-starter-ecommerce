<?php

/*
Учёт загруженных файлов. Одна запись — один загруженный исходник
со всеми нарезанными из него версиями (поле variants, JSON).

Модель читает и пишет таблицу files, а таблицы сущностей — только
по реестру ссылок FILE_REFERENCES (config/files.php): где используется
файл, какие файлы свободны, какие ссылки битые. Файлы на диске создаёт,
сканирует и удаляет сервис app/services/images.php.
*/

function createFileRecord(array $data): int
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO files (module, preset, original_name, mime_type, stored_bytes,
                            variants, uploaded_by, created_at)
         VALUES (:module, :preset, :original_name, :mime_type, :stored_bytes,
                 :variants, :uploaded_by, datetime(\'now\'))'
    );
    $stmt->execute([
        ':module'        => $data['module'],
        ':preset'        => $data['preset'],
        ':original_name' => $data['original_name'],
        ':mime_type'     => $data['mime_type'],
        ':stored_bytes'  => $data['stored_bytes'],
        ':variants'      => $data['variants'],
        ':uploaded_by'   => $data['uploaded_by'],
    ]);

    return (int)$pdo->lastInsertId();
}

function getFileById(int $id): array|false
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT * FROM files WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function deleteFileRecord(int $id): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('DELETE FROM files WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/*
Список файлов для менеджера. Фильтры:
module — files.module, '' — все;
usage  — 'used' | 'unused' | '' — по реестру ссылок FILE_REFERENCES;
search — подстрока исходного имени. LIKE в SQLite не различает регистр
         только у латиницы, кириллица ищется с учётом регистра.
*/
function getFilesPage(array $filters, int $limit, int $offset): array
{
    [$whereSql, $params] = buildFileFilterSql($filters);

    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT files.*, users.email AS uploader_email
         FROM files
         LEFT JOIN users ON users.id = files.uploaded_by
         WHERE ' . $whereSql . '
         ORDER BY files.created_at DESC, files.id DESC
         LIMIT :limit OFFSET :offset'
    );

    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function countFiles(array $filters): int
{
    [$whereSql, $params] = buildFileFilterSql($filters);

    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM files WHERE ' . $whereSql);
    $stmt->execute($params);

    return (int)$stmt->fetchColumn();
}

/*
Условие WHERE и параметры по фильтрам списка. Значения фильтров идут
только в параметры, в SQL подставляется лишь условие из реестра ссылок.
*/
function buildFileFilterSql(array $filters): array
{
    $conditions = ['1 = 1'];
    $params     = [];

    $module = (string)($filters['module'] ?? '');
    $usage  = (string)($filters['usage'] ?? '');
    $search = (string)($filters['search'] ?? '');

    if ($module !== '') {
        $conditions[]      = 'files.module = :module';
        $params[':module'] = $module;
    }

    if ($usage === 'used') {
        $conditions[] = '(' . buildFileUsageCondition() . ')';
    } elseif ($usage === 'unused') {
        $conditions[] = 'NOT (' . buildFileUsageCondition() . ')';
    }

    if ($search !== '') {
        $conditions[]      = "files.original_name LIKE :search ESCAPE '\\'";
        $params[':search'] = '%' . addcslashes($search, '\\%_') . '%';
    }

    return [implode(' AND ', $conditions), $params];
}

/*
Сводка над списком: всего файлов и места, из них не используется.
*/
function getFilesSummary(): array
{
    $unused = 'NOT (' . buildFileUsageCondition() . ')';

    $pdo = getDB();
    $row = $pdo->query(
        'SELECT COUNT(*) AS total_count,
                COALESCE(SUM(stored_bytes), 0) AS total_bytes,
                COALESCE(SUM(CASE WHEN ' . $unused . ' THEN 1 ELSE 0 END), 0) AS unused_count,
                COALESCE(SUM(CASE WHEN ' . $unused . ' THEN stored_bytes ELSE 0 END), 0) AS unused_bytes
         FROM files'
    )->fetch(PDO::FETCH_ASSOC);

    return array_map('intval', $row);
}

// Модули, для которых есть загрузки, — варианты фильтра списка.
function getFileModules(): array
{
    $pdo = getDB();

    return $pdo->query('SELECT DISTINCT module FROM files ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);
}

function getFileUploaderEmail(int $userId): string
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);

    return (string)$stmt->fetchColumn();
}

// Все записи — для сверки с диском в проверке целостности.
function getAllFileRecords(): array
{
    $pdo = getDB();

    return $pdo->query(
        'SELECT id, module, original_name, stored_bytes, variants FROM files ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
}

/*
── Реестр ссылок ──────────────────────────────────────────────────────
Где используется файл, узнаётся обходом FILE_REFERENCES (config/files.php).
Имена таблиц и колонок из реестра подставляются в SQL как идентификаторы,
поэтому каждая строка реестра сверяется со схемой: таблица есть, у неё есть
id, колонка ссылки и колонка названия. Строка, не прошедшая сверку,
пропускается и пишется в лог — опечатка в конфиге не роняет менеджер.
*/

/*
Проверенные строки реестра. Ключ — индекс строки в FILE_REFERENCES:
по нему действия проверки целостности адресуют ссылку.
*/
function getFileReferences(): array
{
    static $references = null;

    if ($references !== null) {
        return $references;
    }

    $references = [];
    $pdo        = getDB();
    $tableStmt  = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name");

    foreach (FILE_REFERENCES as $index => $reference) {
        $table = (string)($reference['table'] ?? '');

        $tableStmt->execute([':name' => $table]);
        $tableExists = (int)$tableStmt->fetchColumn() > 0;

        $columns = [];

        if ($tableExists && isSafeSqlIdentifier($table)) {
            $columns = $pdo->query('PRAGMA table_info(' . quoteSqlIdentifier($table) . ')')->fetchAll(PDO::FETCH_COLUMN, 1);
        }

        $required = ['id', (string)($reference['column'] ?? ''), (string)($reference['title'] ?? '')];

        if (array_diff($required, $columns) !== []) {
            app_write_error_log('Files', 'Строка FILE_REFERENCES #' . $index . ' не совпадает со схемой БД', __FILE__, __LINE__);
            continue;
        }

        $references[$index] = [
            'table'  => $table,
            'column' => (string)$reference['column'],
            'title'  => (string)$reference['title'],
            'label'  => (string)($reference['label'] ?? ''),
            'edit'   => (string)($reference['edit'] ?? ''),
        ];
    }

    return $references;
}

function isSafeSqlIdentifier(string $name): bool
{
    return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
}

function quoteSqlIdentifier(string $name): string
{
    return '"' . $name . '"';
}

/*
Условие «на файл files.id ссылается хоть одна сущность» для WHERE.
Пустой реестр — никто ни на что не ссылается.
*/
function buildFileUsageCondition(): string
{
    $conditions = [];

    foreach (getFileReferences() as $reference) {
        $table  = quoteSqlIdentifier($reference['table']);
        $column = quoteSqlIdentifier($reference['column']);

        $conditions[] = 'EXISTS (SELECT 1 FROM ' . $table . ' WHERE ' . $table . '.' . $column . ' = files.id)';
    }

    return $conditions === [] ? '0' : implode(' OR ', $conditions);
}

// Ссылка на редактирование сущности из шаблона реестра.
function buildFileReferenceUrl(array $reference, int $entityId): string
{
    return $reference['edit'] === '' ? '' : HOST . str_replace('{id}', (string)$entityId, $reference['edit']);
}

/*
Где используется файл: [['label', 'title', 'url'], ...].
*/
function getFileUsages(int $fileId): array
{
    $usages = [];
    $pdo    = getDB();

    foreach (getFileReferences() as $reference) {
        $table  = quoteSqlIdentifier($reference['table']);
        $column = quoteSqlIdentifier($reference['column']);
        $title  = quoteSqlIdentifier($reference['title']);

        $stmt = $pdo->prepare(
            'SELECT id, ' . $title . ' AS title FROM ' . $table . ' WHERE ' . $column . ' = :file_id ORDER BY id'
        );
        $stmt->execute([':file_id' => $fileId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $usages[] = [
                'label' => $reference['label'],
                'title' => (string)$row['title'],
                'url'   => buildFileReferenceUrl($reference, (int)$row['id']),
            ];
        }
    }

    return $usages;
}

/*
Сколько раз используется каждый файл из списка: [fileId => count].
Один запрос на весь список — по подзапросу на строку реестра через UNION ALL.
*/
function countFileUsages(array $fileIds): array
{
    $fileIds = array_values(array_unique(array_map('intval', $fileIds)));
    $counts  = array_fill_keys($fileIds, 0);

    $references = getFileReferences();

    if ($fileIds === [] || $references === []) {
        return $counts;
    }

    $params       = [];
    $placeholders = [];

    foreach ($fileIds as $i => $fileId) {
        $placeholders[]       = ':file' . $i;
        $params[':file' . $i] = $fileId;
    }

    $inList  = implode(', ', $placeholders);
    $selects = [];

    foreach ($references as $reference) {
        $table  = quoteSqlIdentifier($reference['table']);
        $column = quoteSqlIdentifier($reference['column']);

        $selects[] = 'SELECT ' . $column . ' AS file_id, COUNT(*) AS usage_count FROM ' . $table
            . ' WHERE ' . $column . ' IN (' . $inList . ') GROUP BY ' . $column;
    }

    $pdo  = getDB();
    $stmt = $pdo->prepare(implode(' UNION ALL ', $selects));
    $stmt->execute($params);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $counts[(int)$row['file_id']] += (int)$row['usage_count'];
    }

    return $counts;
}

// Файлы, на которые не ссылается ни одна сущность.
function getUnusedFileIds(): array
{
    $pdo = getDB();

    return array_map('intval', $pdo->query(
        'SELECT id FROM files WHERE NOT (' . buildFileUsageCondition() . ') ORDER BY id'
    )->fetchAll(PDO::FETCH_COLUMN));
}

/*
Ссылки из сущностей на несуществующий files.id. Внешний ключ с
ON DELETE SET NULL их не допускает, но он не спасает от правки БД
вручную или от выключенного PRAGMA foreign_keys.
*/
function getBrokenFileReferences(): array
{
    $broken = [];
    $pdo    = getDB();

    foreach (getFileReferences() as $index => $reference) {
        $table  = quoteSqlIdentifier($reference['table']);
        $column = quoteSqlIdentifier($reference['column']);
        $title  = quoteSqlIdentifier($reference['title']);

        $rows = $pdo->query(
            'SELECT id, ' . $title . ' AS title, ' . $column . ' AS file_id FROM ' . $table
            . ' WHERE ' . $column . ' IS NOT NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM files WHERE files.id = ' . $table . '.' . $column . ')'
            . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $broken[] = [
                'reference' => $index,
                'label'     => $reference['label'],
                'entity_id' => (int)$row['id'],
                'title'     => (string)$row['title'],
                'file_id'   => (int)$row['file_id'],
                'url'       => buildFileReferenceUrl($reference, (int)$row['id']),
            ];
        }
    }

    return $broken;
}

/*
Обнуляет битую ссылку сущности. Условие на file_id — чтобы не стереть
ссылку, которую успели заменить на рабочую, пока открыт отчёт.
*/
function clearFileReference(int $referenceIndex, int $entityId, int $fileId): void
{
    $reference = getFileReferences()[$referenceIndex] ?? null;

    if ($reference === null) {
        return;
    }

    $table  = quoteSqlIdentifier($reference['table']);
    $column = quoteSqlIdentifier($reference['column']);

    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'UPDATE ' . $table . ' SET ' . $column . ' = NULL WHERE id = :id AND ' . $column . ' = :file_id'
    );
    $stmt->execute([':id' => $entityId, ':file_id' => $fileId]);
}
