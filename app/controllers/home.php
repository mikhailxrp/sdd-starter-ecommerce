<?php

/*
Контроллер главной страницы.
Принимает запрос → зовёт модель → отдаёт данные в шаблон. Без SQL.

Для карточки к записи добавляются обложка (версия card, если загружена)
и начало текста — первые 150 символов.
*/

require ROOT . 'app/models/posts.php';
require_once ROOT . 'app/services/images.php';

const HOME_POST_PREVIEW_LENGTH = 150;

$posts = [];

foreach (getPublishedPosts(10) as $post) {
    $post['cover']   = getImageVariant($post['cover_variants'], 'card');
    $post['preview'] = truncateText((string)$post['content'], HOME_POST_PREVIEW_LENGTH);
    $posts[]         = $post;
}

renderTemplate('pages/home.tpl', [
    'posts' => $posts,
]);
