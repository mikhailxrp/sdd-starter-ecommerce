<?php

/*
Под-роутер журнала ошибок. Защита уже стоит
в app/controllers/admin/index.php.

    /admin/logs                       → list.php
    /admin/logs/delete-all            → delete-all.php  (POST)
    /admin/logs/ГГГГ-ММ-ДД            → view.php        (GET)
    /admin/logs/ГГГГ-ММ-ДД/download   → download.php    (GET)
    /admin/logs/ГГГГ-ММ-ДД/delete     → delete.php      (POST)

В URL — только дата: имя файла с «.log» Apache мог бы закрыть правилом
FilesMatch из .htaccess. Дата дальше не склеивается с путём:
контроллеры ищут файл через findErrorLog() среди реальных файлов папки.
*/

require_once ROOT . 'app/services/error-logs.php';

$subAction = $segments[2] ?? '';
$action    = $segments[3] ?? '';

if (isset($segments[4])) {
    abort404();
}

if ($subAction === '') {
    require ROOT . 'app/controllers/admin/logs/list.php';
    return;
}

if ($subAction === 'delete-all' && $action === '') {
    require ROOT . 'app/controllers/admin/logs/delete-all.php';
    return;
}

if (isErrorLogDateSafe($subAction)) {
    $logDate = $subAction;

    if ($action === '') {
        require ROOT . 'app/controllers/admin/logs/view.php';
        return;
    }

    if ($action === 'download') {
        require ROOT . 'app/controllers/admin/logs/download.php';
        return;
    }

    if ($action === 'delete') {
        require ROOT . 'app/controllers/admin/logs/delete.php';
        return;
    }
}

abort404();
