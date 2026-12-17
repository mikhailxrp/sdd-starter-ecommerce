<?php

/*
Удаление. Только POST — по GET-ссылке удалять нельзя.
Вместе с записью удаляется её обложка: файлы с диска и строка в files.
*/

require ROOT . 'app/models/posts.php';
require_once ROOT . 'app/services/images.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$post = getPostById($postId);
requireFound($post);

deletePost($postId);

if ((int)($post['cover_file_id'] ?? 0) > 0) {
    deleteStoredImage((int)$post['cover_file_id']);
}

setFlash('success', 'Запись удалена');
redirectTo('admin');
