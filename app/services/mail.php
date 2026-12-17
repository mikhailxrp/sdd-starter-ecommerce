<?php

/*
Отправка писем — единая точка для всего проекта.

Каждое письмо пишется в storage/mail-log/ (см. .docs/app/mail-logger.md).
Если транспорт включён, письмо ещё и уходит по SMTP
(см. .docs/integrations/smtp.md). Итог отправки дописывается в файл лога,
ошибка SMTP — ещё и в лог ошибок.

Настройки берутся у mailSettings(): раздел /admin/smtp, а пока в нём
ничего не сохранено — константы из config/local.php.
*/

require_once ROOT . 'app/services/smtp-transport.php';

/*
false — только если транспорт включён и отправить не удалось.
С выключенным транспортом письмо считается обработанным: оно в логе.
*/
function sendMail(string $to, string $subject, string $body): bool
{
    $settings = mailSettings();
    $from     = APP_NAME . ' <' . $settings['from'] . '>';

    if (!$settings['transport_enabled']) {
        logEmail($to, $subject, $body, $from, 'disabled — только лог');
        return true;
    }

    $smtpError = sendMailViaSmtp($to, $subject, $body, $settings);

    if ($smtpError === '') {
        logEmail($to, $subject, $body, $from, 'smtp — отправлено');
        return true;
    }

    logEmail($to, $subject, $body, $from, 'smtp — ошибка: ' . $smtpError);
    app_write_error_log('Mail', 'SMTP: ' . $smtpError . ' (to: ' . $to . ')', __FILE__, __LINE__);

    return false;
}

/*
Проверка настроек из раздела /admin/smtp: письмо уходит теми настройками,
что сейчас в форме, ещё до их сохранения. Возвращает пустую строку при
успехе, иначе — ответ сервера для показа администратору.

Транспорт при проверке считается включённым: смысл кнопки в том,
чтобы письмо действительно ушло.
*/
function sendTestMail(string $to, array $settings): string
{
    $subject = APP_NAME . ': проверка настроек SMTP';
    $body    = "Это тестовое письмо из раздела «Почта» админки " . APP_NAME . ".\n"
        . "Если оно пришло — настройки SMTP рабочие.\n\n"
        . 'Сервер: ' . $settings['host'] . ':' . (int)$settings['port']
        . ($settings['encryption'] !== '' ? ' (' . $settings['encryption'] . ')' : ' (без шифрования)') . "\n"
        . 'Отправитель: ' . $settings['from'] . "\n"
        . 'Отправлено: ' . date('d.m.Y H:i:s') . "\n";

    $from      = APP_NAME . ' <' . $settings['from'] . '>';
    $smtpError = sendMailViaSmtp($to, $subject, $body, $settings);

    logEmail($to, $subject, $body, $from, $smtpError === ''
        ? 'smtp — тест отправлен'
        : 'smtp — тест не прошёл: ' . $smtpError);

    if ($smtpError !== '') {
        app_write_error_log('Mail', 'SMTP тест: ' . $smtpError . ' (to: ' . $to . ')', __FILE__, __LINE__);
    }

    return $smtpError;
}
