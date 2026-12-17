<?php

require ROOT . 'app/models/posts.php';

renderTemplate('admin/pages/blog/list.tpl', [
    'posts'   => getAllPosts(),
    'success' => getFlash('success'),
]);
