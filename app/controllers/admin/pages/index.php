<?php

/*
Под-роутер управления статическими страницами. Защита уже стоит
в app/controllers/admin/index.php.

    /admin/pages                 → list.php
    /admin/pages/create          → create.php
    /admin/pages/42/edit         → edit.php
    /admin/pages/42/delete       → delete.php
*/

$subAction = $segments[2] ?? '';

if ($subAction === '') {
    require ROOT . 'app/controllers/admin/pages/list.php';
    return;
}

if ($subAction === 'create') {
    require ROOT . 'app/controllers/admin/pages/create.php';
    return;
}

if (is_numeric($subAction)) {
    $pageId = requireNumericId($subAction);
    $action = $segments[3] ?? '';

    if ($action === 'edit') {
        require ROOT . 'app/controllers/admin/pages/edit.php';
        return;
    }

    if ($action === 'delete') {
        require ROOT . 'app/controllers/admin/pages/delete.php';
        return;
    }
}

abort404();
