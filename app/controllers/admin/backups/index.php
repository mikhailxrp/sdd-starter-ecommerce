<?php

/*
Под-роутер резервных копий. Защита уже стоит
в app/controllers/admin/index.php.

    /admin/backups                     → list.php
    /admin/backups/create              → create.php    (POST)
    /admin/backups/upload              → upload.php    (POST)
    /admin/backups/ИМЯ.zip/download    → download.php  (GET)
    /admin/backups/ИМЯ.zip/restore     → restore.php   (GET — подтверждение, POST — восстановление)
    /admin/backups/ИМЯ.zip/delete      → delete.php    (POST)

Имя копии из URL дальше не склеивается с путём: контроллеры ищут
его через findBackup(), а тот — среди реальных файлов папки.
*/

require_once ROOT . 'app/services/backups.php';

$subAction = $segments[2] ?? '';
$action    = $segments[3] ?? '';

if (isset($segments[4])) {
    abort404();
}

if ($subAction === '') {
    require ROOT . 'app/controllers/admin/backups/list.php';
    return;
}

if ($subAction === 'create' && $action === '') {
    require ROOT . 'app/controllers/admin/backups/create.php';
    return;
}

if ($subAction === 'upload' && $action === '') {
    require ROOT . 'app/controllers/admin/backups/upload.php';
    return;
}

if (isBackupNameSafe($subAction)) {
    $backupName = $subAction;

    if ($action === 'download') {
        require ROOT . 'app/controllers/admin/backups/download.php';
        return;
    }

    if ($action === 'restore') {
        require ROOT . 'app/controllers/admin/backups/restore.php';
        return;
    }

    if ($action === 'delete') {
        require ROOT . 'app/controllers/admin/backups/delete.php';
        return;
    }
}

abort404();
