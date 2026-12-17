<?php

/*
Под-роутер файлового менеджера. Защита уже стоит
в app/controllers/admin/index.php.

    /admin/files                         → list.php
    /admin/files/delete-unused           → delete-unused.php       (POST)
    /admin/files/check                   → check.php
    /admin/files/check/download-orphans  → download-orphans.php    (GET)
    /admin/files/check/delete-orphan     → delete-orphan.php       (POST)
    /admin/files/check/delete-all-orphans → delete-all-orphans.php (POST)
    /admin/files/check/clear-reference   → clear-reference.php     (POST)
    /admin/files/42                      → view.php
    /admin/files/42/delete               → delete.php              (POST)
*/

$subAction = $segments[2] ?? '';
$action    = $segments[3] ?? '';

if ($subAction === '') {
    require ROOT . 'app/controllers/admin/files/list.php';
    return;
}

if ($subAction === 'delete-unused' && $action === '') {
    require ROOT . 'app/controllers/admin/files/delete-unused.php';
    return;
}

if ($subAction === 'check') {
    if ($action === '') {
        require ROOT . 'app/controllers/admin/files/check.php';
        return;
    }

    if ($action === 'download-orphans') {
        require ROOT . 'app/controllers/admin/files/download-orphans.php';
        return;
    }

    if ($action === 'delete-orphan') {
        require ROOT . 'app/controllers/admin/files/delete-orphan.php';
        return;
    }

    if ($action === 'delete-all-orphans') {
        require ROOT . 'app/controllers/admin/files/delete-all-orphans.php';
        return;
    }

    if ($action === 'clear-reference') {
        require ROOT . 'app/controllers/admin/files/clear-reference.php';
        return;
    }
}

if (is_numeric($subAction)) {
    $fileId = requireNumericId($subAction);

    if ($action === '') {
        require ROOT . 'app/controllers/admin/files/view.php';
        return;
    }

    if ($action === 'delete') {
        require ROOT . 'app/controllers/admin/files/delete.php';
        return;
    }
}

abort404();
