<?php

/*
Смена email для входа. Адрес — единственный способ восстановить доступ,
поэтому вместе со сменой гасятся неиспользованные ссылки сброса (они
уходили на прежний адрес), а на прежний адрес уходит уведомление:
если смену затеял не владелец, это будет видно.

Сценарий целиком — .docs/product/logic/admin-auth.md.
*/

require_once ROOT . 'app/models/users.php';
require_once ROOT . 'app/models/password_resets.php';
require_once ROOT . 'app/services/mail.php';

/*
Адрес приходит уже приведённым к нижнему регистру и проверенным:
формат — валидатором, занятость — isEmailTakenByOtherUser().
*/
function changeUserEmail(int $userId, string $newEmail): void
{
    $user     = getUserById($userId);
    $oldEmail = $user !== false ? (string)$user['email'] : '';

    updateUserEmail($userId, $newEmail);
    invalidateUserPasswordResets($userId);

    if ($oldEmail !== '') {
        sendMail(
            $oldEmail,
            'Email для входа изменён — ' . APP_NAME,
            buildEmailChangeNoticeBody($oldEmail, $newEmail)
        );
    }
}

function isEmailTakenByOtherUser(string $email, int $userId): bool
{
    $user = getUserByEmail($email);

    return $user !== false && (int)$user['id'] !== $userId;
}

function buildEmailChangeNoticeBody(string $oldEmail, string $newEmail): string
{
    return implode("\n", [
        'Здравствуйте!',
        '',
        'Email для входа на сайт «' . APP_NAME . '» изменён.',
        '',
        'Прежний адрес: ' . $oldEmail,
        'Новый адрес: ' . $newEmail,
        '',
        'Это письмо — последнее, которое приходит на прежний адрес.',
        'Если вы не меняли email, немедленно свяжитесь с администратором сайта:',
        'доступ к админке есть у того, кто знает пароль и новый адрес.',
    ]);
}
