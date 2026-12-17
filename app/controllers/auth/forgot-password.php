<?php

/*
«Забыли пароль?». Ответ после отправки один и тот же, есть адрес
в базе или нет, — форма не выдаёт список пользователей.
*/

require ROOT . 'app/services/password-reset.php';
require ROOT . 'app/validators/AuthValidator.php';

$errors = [];
$input  = ['email' => ''];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input  = ['email' => mb_strtolower(trim($_POST['email'] ?? ''))];
    $errors = validateForgotPasswordData($input);

    if (empty($errors)) {
        requestPasswordReset($input['email']);

        setFlash('sent', 'Если адрес ' . $input['email'] . ' зарегистрирован, на него ушло письмо со ссылкой. '
            . 'Она действует ' . PASSWORD_RESET_LIFETIME_MINUTES . ' минут. Письма нет — проверьте «Спам».');
        redirectTo('forgot-password');
    }
}

renderTemplate('admin/pages/auth/forgot-password.tpl', [
    'input'  => $input,
    'errors' => $errors,
    'sent'   => getFlash('sent'),
]);
