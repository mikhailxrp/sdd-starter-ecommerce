<?php

/*
Смена пароля — общая для сброса по ссылке и для смены в админке.
*/

require_once ROOT . 'app/models/users.php';
require_once ROOT . 'app/models/password_resets.php';

function checkUserPassword(int $userId, string $password): bool
{
    $user = getUserById($userId);

    return $user !== false && password_verify($password, (string)$user['password_hash']);
}

/*
Новый хеш и отмена всех неиспользованных ссылок сброса:
письмо, отправленное до смены пароля, больше не сработает.
*/
function changeUserPassword(int $userId, string $newPassword): void
{
    updateUserPasswordHash($userId, password_hash($newPassword, PASSWORD_DEFAULT));
    invalidateUserPasswordResets($userId);
}
