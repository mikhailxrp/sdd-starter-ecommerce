<?php

/*
Массовое удаление всех файлов, на которые не ссылается ни одна сущность.
Список берётся заново в момент запроса, а не из формы: файл, который
успели прикрепить к записи, пока открыта страница, не удалится.
*/

require_once ROOT . 'app/services/images.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$unusedIds = getUnusedFileIds();

foreach ($unusedIds as $unusedId) {
    deleteStoredImage($unusedId);
}

$count = count($unusedIds);

setFlash('success', $count === 0
    ? 'Неиспользуемых файлов нет'
    : 'Удалено ' . $count . ' ' . pluralRu($count, 'неиспользуемый файл', 'неиспользуемых файла', 'неиспользуемых файлов'));
redirectTo('admin/files');
