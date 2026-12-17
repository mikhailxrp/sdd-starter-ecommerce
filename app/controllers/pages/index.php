<?php

/*
Под-роутер публичного раздела /pages.
Публично доступны список опубликованных страниц и просмотр одной из них.
Управление — в админке: app/controllers/admin/pages/.

    /pages                 → list.php
    /pages/privacy-policy  → view.php
*/

$pageSlug = $segments[1] ?? '';

if (isset($segments[2])) {
    abort404();
}

if ($pageSlug === '') {
    require ROOT . 'app/controllers/pages/list.php';
    return;
}

require ROOT . 'app/controllers/pages/view.php';
