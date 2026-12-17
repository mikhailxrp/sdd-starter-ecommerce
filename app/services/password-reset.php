<?php

/*
Сброс пароля по ссылке из письма.

Токен — 32 случайных байта в hex, уходит только в письмо.
В БД хранится его SHA-256. Ссылка живёт PASSWORD_RESET_LIFETIME_MINUTES
и срабатывает один раз. Сценарий целиком — .docs/product/logic/admin-auth.md.
*/

require_once ROOT . 'app/models/users.php';
require_once ROOT . 'app/models/password_resets.php';
require_once ROOT . 'app/services/password.php';
require_once ROOT . 'app/services/mail.php';

const PASSWORD_RESET_LIFETIME_MINUTES = 60;

// Не больше стольких писем одному пользователю за окно — защита
// от того, чтобы форму использовали для рассылки на чужой адрес.
const PASSWORD_RESET_MAX_REQUESTS = 3;
const PASSWORD_RESET_WINDOW_MINUTES = 60;

/*
Ничего не возвращает намеренно: контроллер показывает один и тот же
ответ, есть такой адрес в базе или нет.
*/
function requestPasswordReset(string $email): void
{
    $user = getUserByEmail($email);

    if ($user === false) {
        return;
    }

    $userId = (int)$user['id'];

    if (countRecentPasswordResets($userId, PASSWORD_RESET_WINDOW_MINUTES) >= PASSWORD_RESET_MAX_REQUESTS) {
        return;
    }

    invalidateUserPasswordResets($userId);

    $token = bin2hex(random_bytes(32));
    createPasswordReset($userId, hashPasswordResetToken($token), PASSWORD_RESET_LIFETIME_MINUTES);

    sendMail(
        (string)$user['email'],
        'Сброс пароля — ' . APP_NAME,
        buildPasswordResetEmailBody($token)
    );
}

function findPasswordResetByToken(string $token): array|false
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return false;
    }

    return getActivePasswordResetByTokenHash(hashPasswordResetToken($token));
}

/*
Меняет пароль и возвращает пользователя — контроллер сразу
выполняет вход. changeUserPassword() гасит и эту ссылку.
*/
function completePasswordReset(array $passwordReset, string $newPassword): array|false
{
    $userId = (int)$passwordReset['user_id'];

    changeUserPassword($userId, $newPassword);

    return getUserById($userId);
}

function hashPasswordResetToken(string $token): string
{
    return hash('sha256', $token);
}

function buildPasswordResetEmailBody(string $token): string
{
    $resetUrl = siteUrl() . 'reset-password/' . $token;

    return implode("\n", [
        'Здравствуйте!',
        '',
        'Кто-то запросил сброс пароля для входа на сайт «' . APP_NAME . '».',
        'Чтобы задать новый пароль, откройте ссылку:',
        '',
        $resetUrl,
        '',
        'Ссылка действует ' . PASSWORD_RESET_LIFETIME_MINUTES . ' минут и срабатывает один раз.',
        'Если вы не запрашивали сброс, просто удалите это письмо — пароль останется прежним.',
    ]);
}
