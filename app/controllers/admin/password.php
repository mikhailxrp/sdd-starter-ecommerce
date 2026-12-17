<?php

/*
Смена пароля вошедшим админом: текущий пароль + новый + повтор.
Защита — в под-роутере app/controllers/admin/index.php.
*/

require ROOT . 'app/services/password.php';
require ROOT . 'app/validators/AuthValidator.php';

$errors = [];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input = [
        'current_password' => (string)($_POST['current_password'] ?? ''),
        'password'         => (string)($_POST['password'] ?? ''),
        'password_confirm' => (string)($_POST['password_confirm'] ?? ''),
    ];

    $errors = validatePasswordChangeData($input);

    if (!isset($errors['current_password']) && !checkUserPassword(currentUserId(), $input['current_password'])) {
        $errors['current_password'] = 'Текущий пароль указан неверно';
    }

    if (empty($errors)) {
        changeUserPassword(currentUserId(), $input['password']);
        session_regenerate_id(true);

        setFlash('success', 'Пароль изменён');
        redirectTo('admin');
    }
}

renderTemplate('admin/pages/password.tpl', [
    'errors' => $errors,
]);
