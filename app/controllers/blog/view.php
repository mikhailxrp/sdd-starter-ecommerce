<?php

require ROOT . 'app/models/posts.php';
require_once ROOT . 'app/services/images.php';

$post = getPostBySlug($postSlug);
requireFound($post);

if ($post['status'] !== 'published') {
    abort404();
}

renderTemplate('pages/blog/view.tpl', [
    'post'  => $post,
    'cover' => getImageVariant($post['cover_variants'], 'full'),
]);
