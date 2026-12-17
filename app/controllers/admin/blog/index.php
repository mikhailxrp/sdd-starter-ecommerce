<?php

/*
Под-роутер управления записями. Защита уже стоит
в app/controllers/admin/index.php.

    /admin/blog                  → редирект на /admin (список)
    /admin/blog/create           → create.php
    /admin/blog/42/edit          → edit.php
    /admin/blog/42/delete        → delete.php
*/

$subAction = $segments[2] ?? '';

if ($subAction === '') {
    redirectTo('admin');
}

if ($subAction === 'create') {
    require ROOT . 'app/controllers/admin/blog/create.php';
    return;
}

if (is_numeric($subAction)) {
    $postId = requireNumericId($subAction);
    $action = $segments[3] ?? '';

    if ($action === 'edit') {
        require ROOT . 'app/controllers/admin/blog/edit.php';
        return;
    }

    if ($action === 'delete') {
        require ROOT . 'app/controllers/admin/blog/delete.php';
        return;
    }
}

abort404();
