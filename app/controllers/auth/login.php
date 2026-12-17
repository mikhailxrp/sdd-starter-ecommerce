<?php

/*
Вход. Ошибка неверной пары всегда одна и та же — по ней нельзя
понять, существует ли email. После 5 неудач за 15 минут
пара email + IP блокируется (app/services/login.php).
*/

require ROOT . 'app/services/login.php';
require ROOT . 'app/validators/AuthValidator.php';

if (isLoggedIn()) {
    redirectTo('admin');
}

$errors = [];
$input  = ['email' => ''];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input    = ['email' => mb_strtolower(trim($_POST['email'] ?? ''))];
    $password = (string)($_POST['password'] ?? '');
    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    $errors = validateLoginData($input + ['password' => $password]);

    if (empty($errors) && isLoginLocked($input['email'], $clientIp)) {
        $errors['form'] = 'Слишком много неудачных попыток. Вход для этого адреса закрыт на '
            . LOGIN_LOCK_MINUTES . ' минут — или восстановите пароль по почте.';
    }

    if (empty($errors)) {
        $user = attemptLogin($input['email'], $password, $clientIp);

        if ($user !== false) {
            loginUser($user);
            redirectTo(pullAuthReturnPath('admin'));
        }

        $errors['form'] = 'Неверный email или пароль';
    }
}

renderTemplate('admin/pages/auth/login.tpl', [
    'input'   => $input,
    'errors'  => $errors,
    'success' => getFlash('success'),
]);
