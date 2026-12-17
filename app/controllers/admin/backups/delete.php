<?php

/*
Удалить копию из storage/backups.
*/

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

if (deleteBackup($backupName)) {
    setFlash('success', 'Копия ' . $backupName . ' удалена');
} else {
    setFlash('error', 'Копия не найдена — возможно, она уже удалена');
}

redirectTo('admin/backups');
