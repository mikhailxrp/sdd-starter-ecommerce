<?php

/*
Загрузить готовый архив копии. Архив проверяется целиком и встаёт
в список; восстановление — отдельным действием со страницы копии.
*/

require_once ROOT . 'app/validators/BackupValidator.php';

if (!isPost()) {
    abort404();
}

// Запрос больше post_max_size приходит без $_POST — CSRF-токена нет,
// но это не подделка, а слишком большой файл.
if (isPostTooLarge()) {
    setFlash('upload_error', 'Файл больше ' . formatFileSize(backupUploadLimit()) . ' — положите его в storage/backups по FTP или SSH');
    redirectTo('admin/backups#backup-upload');
}

if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$uploadedFile = $_FILES['backup'] ?? [];
$errors       = validateBackupUpload($uploadedFile);

if ($errors !== []) {
    setFlash('upload_error', $errors['backup']);
    redirectTo('admin/backups#backup-upload');
}

$result = importUploadedBackup($uploadedFile);

if ($result['ok']) {
    setFlash('success', 'Архив проверен и добавлен в список: ' . $result['name'] . '. Восстановить из него — кнопкой в строке копии');
    redirectTo('admin/backups');
}

// Ошибка показывается у поля формы — ведём сразу к ней.
setFlash('upload_error', 'Архив не принят. ' . $result['error']);
redirectTo('admin/backups#backup-upload');
