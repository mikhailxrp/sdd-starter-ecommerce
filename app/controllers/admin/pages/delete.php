<?php

/*
Удаление. Только POST — по GET-ссылке удалять нельзя.
Вместе со страницей удаляется её обложка: файлы с диска и строка в files.
*/

require ROOT . 'app/models/pages.php';
require_once ROOT . 'app/services/images.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$page = getPageById($pageId);
requireFound($page);

deletePage($pageId);

if ((int)($page['cover_file_id'] ?? 0) > 0) {
    deleteStoredImage((int)$page['cover_file_id']);
}

setFlash('success', 'Страница удалена');
redirectTo('admin/pages');
