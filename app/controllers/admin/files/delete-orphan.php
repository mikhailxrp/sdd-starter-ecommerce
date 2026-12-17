<?php

/*
Удаление файла-сироты — файла в папке загрузок без записи в files.
Путь из формы сверяется со свежим списком сирот в сервисе.
*/

require_once ROOT . 'app/services/images.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$path = trim((string)($_POST['path'] ?? ''));

if (deleteOrphanUpload($path)) {
    setFlash('success', 'Файл ' . $path . ' удалён с диска');
} else {
    setFlash('error', 'Файл не найден среди файлов без записи — возможно, он уже удалён');
}

redirectTo('admin/files/check');
