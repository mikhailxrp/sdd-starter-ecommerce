<?php

/*
Список дней, за которые есть журнал ошибок, с числом записей по важности.
*/

$logs = listErrorLogs();

renderTemplate('admin/pages/logs/list.tpl', [
    'logs'       => $logs,
    'totalBytes' => getErrorLogsTotalBytes($logs),
    'today'      => date('Y-m-d'),
    'success'    => getFlash('success'),
    'error'      => getFlash('error'),
]);
