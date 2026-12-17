<?php

/*
Под-роутер публичного раздела /blog.
Публично доступен только просмотр опубликованной записи.
Управление записями — в админке: app/controllers/admin/blog/.

    /blog/my-slug          → view.php
*/

$postSlug = $segments[1] ?? '';

if ($postSlug === '' || isset($segments[2])) {
    abort404();
}

require ROOT . 'app/controllers/blog/view.php';
