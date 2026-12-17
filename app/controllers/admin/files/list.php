<?php

/*
Список всех загруженных файлов проекта. Фильтры — GET-параметры
обычной формы: module, usage (used | unused), q — поиск по исходному имени.
Новые сверху, по 24 на страницу.
*/

require_once ROOT . 'app/services/images.php';

const FILES_PER_PAGE = 24;

$modules = getFileModules();

$filters = [
    'module' => trim((string)($_GET['module'] ?? '')),
    'usage'  => trim((string)($_GET['usage'] ?? '')),
    'search' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
];

// Значение не из списка — фильтр не применяется, а не ошибка.
if (!in_array($filters['module'], $modules, true)) {
    $filters['module'] = '';
}

if (!in_array($filters['usage'], ['used', 'unused'], true)) {
    $filters['usage'] = '';
}

$totalFound = countFiles($filters);
$pageCount  = max(1, (int)ceil($totalFound / FILES_PER_PAGE));
$page       = min(max(1, (int)($_GET['page'] ?? 1)), $pageCount);

$files  = getFilesPage($filters, FILES_PER_PAGE, ($page - 1) * FILES_PER_PAGE);
$counts = countFileUsages(array_column($files, 'id'));

foreach ($files as &$file) {
    $file['preview'] = getFilePreviewImage((string)$file['variants']);
    // Подробности — только для используемых: остальным хватает счётчика.
    $file['usages'] = ($counts[(int)$file['id']] ?? 0) > 0 ? getFileUsages((int)$file['id']) : [];
}
unset($file);

// Параметры текущих фильтров — для ссылок пагинации.
$query = array_filter([
    'module' => $filters['module'],
    'usage'  => $filters['usage'],
    'q'      => $filters['search'],
], fn($value) => $value !== '');

renderTemplate('admin/pages/files/list.tpl', [
    'files'      => $files,
    'filters'    => $filters,
    'modules'    => $modules,
    'summary'    => getFilesSummary(),
    'totalFound' => $totalFound,
    'page'       => $page,
    'pageCount'  => $pageCount,
    'query'      => $query,
    'success'    => getFlash('success'),
    'error'      => getFlash('error'),
]);
