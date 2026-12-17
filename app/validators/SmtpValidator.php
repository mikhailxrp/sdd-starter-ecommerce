<?php

/*
Валидатор формы раздела «Почта» (/admin/smtp).

На вход — уже разобранный массив настроек в том же виде, что у mailSettings().
Связь с сервером не проверяется: это дело кнопки «Отправить тестовое письмо».

Включённый транспорт требует заполненных хоста, порта и отправителя:
без них письмо всё равно не уйдёт, и лучше сказать об этом в форме,
чем в логе. Выключенный — проверяет только то, что заполнено,
иначе SMTP нельзя было бы выключить, не заполнив его настройки.
*/
function validateMailSettingsData(array $settings): array
{
    $errors  = [];
    $enabled = (bool)($settings['transport_enabled'] ?? false);

    $from = (string)($settings['from'] ?? '');

    if ($from === '') {
        if ($enabled) {
            $errors['from'] = 'Введите адрес отправителя';
        }
    } elseif (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
        $errors['from'] = 'Проверьте адрес: похоже, в нём опечатка';
    }

    if ($enabled && (string)($settings['host'] ?? '') === '') {
        $errors['host'] = 'Введите хост SMTP-сервера';
    }

    $port = (int)($settings['port'] ?? 0);

    if ($port === 0) {
        if ($enabled) {
            $errors['port'] = 'Введите порт';
        }
    } elseif ($port < 1 || $port > 65535) {
        $errors['port'] = 'Порт — число от 1 до 65535';
    }

    if (!in_array((string)($settings['encryption'] ?? ''), SMTP_ENCRYPTIONS, true)) {
        $errors['encryption'] = 'Выберите шифрование из списка';
    }

    // Пароль без логина уйдёт в никуда, логин без пароля сервер не примет.
    // Пустой логин — сервер без авторизации (Mailpit), это допустимо.
    if ((string)($settings['username'] ?? '') !== '' && (string)($settings['password'] ?? '') === '') {
        $errors['password'] = 'К логину нужен пароль';
    }

    $timeout = (int)($settings['timeout'] ?? 0);

    if ($timeout < 1 || $timeout > 120) {
        $errors['timeout'] = 'Таймаут — от 1 до 120 секунд';
    }

    return $errors;
}
