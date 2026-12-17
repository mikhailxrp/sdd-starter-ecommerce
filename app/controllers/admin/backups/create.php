<?php

/*
Создать копию текущего состояния: база и загруженные файлы.
*/

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$result = createBackup('backup', currentUserEmail());

if ($result['ok']) {
    setFlash('success', 'Копия создана: ' . $result['name']);
} else {
    setFlash('error', $result['error']);
}

redirectTo('admin/backups');
