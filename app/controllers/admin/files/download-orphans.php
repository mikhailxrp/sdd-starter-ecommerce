<?php

/*
Выгрузка всех файлов-сирот одним ZIP-архивом.

Действие читающее, поэтому GET: ничего не меняется, а PRG-паттерн
к отдаче файла неприменим — после POST редиректить некуда.
Раздел уже закрыт requireAdmin() в app/controllers/admin/index.php,
а сами файлы и так лежат в публичной папке загрузок.

Архив временный: отдали — удалили.
*/

require_once ROOT . 'app/services/images.php';

$archivePath = createOrphanUploadsArchive();

if ($archivePath === null) {
    setFlash('error', 'Файлов без записи нет — архивировать нечего');
    redirectTo('admin/files/check');
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . basename($archivePath) . '"');
header('Content-Length: ' . filesize($archivePath));
header('Cache-Control: no-store');

readfile($archivePath);
unlink($archivePath);
exit;
