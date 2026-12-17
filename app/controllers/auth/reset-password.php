<?php

/*
Новый пароль по ссылке из письма: /reset-password/{token}.
Недействительная ссылка — не 404, а понятное объяснение
и путь к новой ссылке.
*/

require ROOT . 'app/services/password-reset.php';
require ROOT . 'app/validators/AuthValidator.php';

$resetToken    = (string)($segments[1] ?? '');
$passwordReset = findPasswordResetByToken($resetToken);
$errors        = [];

if ($passwordReset !== false && isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input = [
        'password'         => (string)($_POST['password'] ?? ''),
        'password_confirm' => (string)($_POST['password_confirm'] ?? ''),
    ];

    $errors = validateNewPasswordData($input);

    if (empty($errors)) {
        $user = completePasswordReset($passwordReset, $input['password']);
        requireFound($user);

        loginUser($user);
        setFlash('success', 'Пароль изменён. Вы вошли в админку');
        redirectTo('admin');
    }
}

renderTemplate('admin/pages/auth/reset-password.tpl', [
    'isValidLink' => $passwordReset !== false,
    'resetToken'  => $resetToken,
    'errors'      => $errors,
]);
