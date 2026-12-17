<?php

/*
Скачать файл журнала за день целиком. Действие читающее, поэтому GET —
как скачивание резервной копии. Раздел закрыт requireAdmin(), сама папка
storage/logs закрыта от веба.
*/

$log = findErrorLog($logDate);
requireFound($log);

header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $log['name'] . '"');
header('Content-Length: ' . $log['bytes']);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

readfile($log['path']);
exit;
