<?php

/*
Смена email для входа: новый адрес + текущий пароль.
Защита — в под-роутере app/controllers/admin/index.php.
*/

require ROOT . 'app/services/password.php';
require ROOT . 'app/services/email-change.php';
require ROOT . 'app/validators/AuthValidator.php';

$errors = [];
$input  = ['email' => currentUserEmail()];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input['email']   = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $currentPassword  = (string)($_POST['current_password'] ?? '');

    $errors = validateEmailChangeData([
        'email'            => $input['email'],
        'current_password' => $currentPassword,
    ]);

    if (!isset($errors['email']) && $input['email'] === currentUserEmail()) {
        $errors['email'] = 'Это и есть текущий адрес';
    }

    if (!isset($errors['email']) && isEmailTakenByOtherUser($input['email'], currentUserId())) {
        $errors['email'] = 'Этот адрес уже занят';
    }

    if (!isset($errors['current_password']) && !checkUserPassword(currentUserId(), $currentPassword)) {
        $errors['current_password'] = 'Текущий пароль указан неверно';
    }

    if (empty($errors)) {
        changeUserEmail(currentUserId(), $input['email']);
        setCurrentUserEmail($input['email']);

        setFlash('success', 'Email изменён. Вход теперь по адресу ' . $input['email']);
        redirectTo('admin');
    }
}

renderTemplate('admin/pages/email.tpl', [
    'errors' => $errors,
    'input'  => $input,
]);
