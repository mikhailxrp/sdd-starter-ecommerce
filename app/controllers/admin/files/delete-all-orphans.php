<?php

/*
Массовое удаление всех файлов-сирот — файлов в папке загрузок
без записи в files. Список берётся заново в момент запроса,
а не из формы: файл, который успели учесть, пока открыта страница,
не удалится.
*/

require_once ROOT . 'app/services/images.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$count = deleteAllOrphanUploads();

setFlash('success', $count === 0
    ? 'Файлов без записи нет'
    : 'Удалено с диска ' . $count . ' ' . pluralRu($count, 'файл', 'файла', 'файлов'));
redirectTo('admin/files/check');
