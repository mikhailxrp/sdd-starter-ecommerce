<?php

/*
Восстановление из копии.
GET  — страница подтверждения: что в копии, что произойдёт, поле пароля.
POST — восстановление. Нужен текущий пароль админа: действие заменяет
       всю базу и все загрузки, одной украденной сессии для него мало.

После восстановления в базе другие пользователи и пароли — сессия
сбрасывается, войти нужно заново с паролем, который действовал
на момент создания копии.
*/

require_once ROOT . 'app/services/password.php';

$backup = findBackup($backupName);
requireFound($backup);

$errors = [];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $password = (string)($_POST['password'] ?? '');

    if ($password === '' || !checkUserPassword(currentUserId(), $password)) {
        usleep(500000);
        $errors['password'] = 'Пароль неверный';
    }

    if ($errors === []) {
        $result = restoreBackup($backup['name'], currentUserEmail());

        if ($result['ok']) {
            logoutUser();
            setFlash('success', 'Сайт восстановлен из копии ' . $backup['name']
                . '. Войдите с паролем, который действовал на момент её создания. '
                . 'Состояние до восстановления сохранено в копии ' . $result['safety']);
            redirectTo('login');
        }

        setFlash('error', 'Восстановление не выполнено: ' . $result['error']
            . ($result['safety'] !== '' ? ' Страховочная копия: ' . $result['safety'] : ''));
        redirectTo('admin/backups');
    }
}

renderTemplate('admin/pages/backups/restore.tpl', [
    'backup'      => $backup,
    'schema'      => $backup['manifest'] !== null ? compareBackupSchema($backup['manifest']) : null,
    'errors'      => $errors,
    'unavailable' => backupUnavailableReason(),
]);
