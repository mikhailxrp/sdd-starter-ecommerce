<?php

/*
Записи журнала за один день. GET-параметры обычной формы:
    severity — error | warning | module, пусто — все;
    q        — подстрока в сообщении, файле или адресе;
    view     — grouped (одинаковые записи вместе, по умолчанию) | all (все по времени).
Свежие сверху, по ERROR_LOG_PER_PAGE на страницу.
*/

$log = findErrorLog($logDate);
requireFound($log);

$filters = [
    'severity' => trim((string)($_GET['severity'] ?? '')),
    'search'   => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
    'view'     => trim((string)($_GET['view'] ?? '')),
];

// Значение не из списка — фильтр не применяется, а не ошибка.
if (!array_key_exists($filters['severity'], ERROR_LOG_SEVERITY_LABELS)) {
    $filters['severity'] = '';
}

if ($filters['view'] !== 'all') {
    $filters['view'] = 'grouped';
}

$read     = readErrorLogEntries($log['path']);
$entries  = filterErrorLogEntries($read['entries'], $filters['severity'], $filters['search']);
$items    = $filters['view'] === 'all' ? array_reverse($entries) : groupErrorLogEntries($entries);

$pageCount = max(1, (int)ceil(count($items) / ERROR_LOG_PER_PAGE));
$page      = min(max(1, (int)($_GET['page'] ?? 1)), $pageCount);
$pageItems = array_slice($items, ($page - 1) * ERROR_LOG_PER_PAGE, ERROR_LOG_PER_PAGE);

// Параметры текущих фильтров — для ссылок пагинации.
$query = array_filter([
    'severity' => $filters['severity'],
    'q'        => $filters['search'],
    'view'     => $filters['view'] === 'all' ? 'all' : '',
], fn($value) => $value !== '');

renderTemplate('admin/pages/logs/view.tpl', [
    'log'          => $log,
    'items'        => $pageItems,
    'filters'      => $filters,
    // Обрезанный файл пересчитывается целиком: в шапке — все записи дня.
    'totalEntries' => $read['truncated'] ? array_sum(countErrorLogEntries($log['path'])) : count($read['entries']),
    'foundEntries' => count($entries),
    'foundItems'   => count($items),
    'truncated'    => $read['truncated'],
    'page'         => $page,
    'pageCount'    => $pageCount,
    'query'        => $query,
]);
