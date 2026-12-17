<?php

/*
Скачать копию. Действие читающее, поэтому GET — как выгрузка сирот
в файловом менеджере. Раздел закрыт requireAdmin(), а сам файл
лежит в storage/backups, куда веб-сервер напрямую не пускает.
*/

$backup = findBackup($backupName);
requireFound($backup);

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $backup['name'] . '"');
header('Content-Length: ' . $backup['bytes']);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

readfile($backup['path']);
exit;
