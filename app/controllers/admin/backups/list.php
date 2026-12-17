<?php

/*
Список резервных копий и форма загрузки готового архива.
*/

require_once ROOT . 'app/validators/BackupValidator.php';

$backups = listBackups();

renderTemplate('admin/pages/backups/list.tpl', [
    'backups'     => $backups,
    'totalBytes'  => getBackupsTotalBytes($backups),
    'freeBytes'   => getBackupFreeSpace(),
    'unavailable' => backupUnavailableReason(),
    'uploadLimit' => backupUploadLimit(),
    'uploadError' => getFlash('upload_error'),
    'success'     => getFlash('success'),
    'error'       => getFlash('error'),
]);
