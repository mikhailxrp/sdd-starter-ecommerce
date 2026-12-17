<?php

/*
Модель статических страниц. Файл с функциями, не класс.
Здесь и только здесь пишется SQL. Модель ничего не рендерит,
не редиректит и не вызывает сервисы.

Все параметры передаются через prepared statements.
Конкатенация переменных в SQL запрещена.
*/

/*
Список для публичного раздела /pages — только названия и адреса:
содержимое страницы в списке не нужно.
*/
function getPublishedPages(int $limit = 100, int $offset = 0): array
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT id, title, slug
         FROM pages
         WHERE status = :status
         ORDER BY position ASC, title ASC
         LIMIT :limit OFFSET :offset'
    );

    // LIMIT/OFFSET — только через bindValue с PARAM_INT.
    $stmt->bindValue(':status', 'published');
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getAllPages(): array
{
    $pdo  = getDB();
    $stmt = $pdo->query(
        'SELECT id, title, slug, status, position, created_at, updated_at
         FROM pages
         ORDER BY position ASC, created_at DESC'
    );

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getPageById(int $id): array|false
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT pages.*, files.variants AS cover_variants
         FROM pages
         LEFT JOIN files ON files.id = pages.cover_file_id
         WHERE pages.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getPageBySlug(string $slug): array|false
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT pages.*, files.variants AS cover_variants
         FROM pages
         LEFT JOIN files ON files.id = pages.cover_file_id
         WHERE pages.slug = :slug
         LIMIT 1'
    );
    $stmt->execute([':slug' => $slug]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function createPage(array $data): int
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO pages (title, slug, excerpt, content, status, created_at, updated_at)
         VALUES (:title, :slug, :excerpt, :content, :status, datetime(\'now\'), datetime(\'now\'))'
    );
    $stmt->execute([
        ':title'   => $data['title'],
        ':slug'    => $data['slug'],
        ':excerpt' => $data['excerpt'],
        ':content' => $data['content'],
        ':status'  => $data['status'],
    ]);

    return (int)$pdo->lastInsertId();
}

function updatePage(int $id, array $data): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'UPDATE pages
         SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
             status = :status, updated_at = datetime(\'now\')
         WHERE id = :id'
    );
    $stmt->execute([
        ':title'   => $data['title'],
        ':slug'    => $data['slug'],
        ':excerpt' => $data['excerpt'],
        ':content' => $data['content'],
        ':status'  => $data['status'],
        ':id'      => $id,
    ]);
}

/*
Обложка — ID записи в files или null, если обложки нет.
Файлы на диске модель не трогает: их удаляет сервис images.php.
*/
function setPageCover(int $id, ?int $fileId): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('UPDATE pages SET cover_file_id = :file_id, updated_at = datetime(\'now\') WHERE id = :id');
    $stmt->bindValue(':file_id', $fileId, $fileId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
}

function deletePage(int $id): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('DELETE FROM pages WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/*
Транслитерация заголовка в slug.
Slug формируется один раз при создании и при правке заголовка
не пересчитывается — иначе ломаются внешние ссылки, а на статические
страницы ссылаются из футера, договоров и писем.
*/
function generatePageSlug(string $title): string
{
    $translit = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];

    $slug = mb_strtolower(trim($title));
    $slug = strtr($slug, $translit);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    return $slug !== '' ? $slug : 'page';
}

/*
Уникальность slug: к базовому добавляется -2, -3 и т. д.
$excludeId — при правке исключаем саму страницу из проверки.
*/
function makeUniquePageSlug(string $baseSlug, int $excludeId = 0): string
{
    $slug    = $baseSlug;
    $counter = 2;

    while (true) {
        $existing = getPageBySlug($slug);

        if ($existing === false || (int)$existing['id'] === $excludeId) {
            return $slug;
        }

        $slug = $baseSlug . '-' . $counter;
        $counter++;
    }
}
