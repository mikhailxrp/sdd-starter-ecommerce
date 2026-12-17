<?php

/*
Отправка письма по SMTP через PHPMailer (vendor/, ставится composer install).
Настройки приходят массивом от mailSettings() — из админки или из config/.
Подробности и настройка Gmail — .docs/integrations/smtp.md.

Сам ничего не логирует: результат возвращает в sendMail(),
а та пишет его в mail-log и в лог ошибок.
*/

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

require_once ROOT . 'app/services/mail-settings.php';

/*
Транспорт включён, но без хоста слать некуда. Логин без пароля
(или наоборот) — почти наверняка недописанные настройки.
*/
function getSmtpConfigError(array $settings): string
{
    if ((string)$settings['host'] === '' || (int)$settings['port'] <= 0) {
        return 'хост или порт SMTP не заданы';
    }

    if (((string)$settings['username'] === '') !== ((string)$settings['password'] === '')) {
        return 'логин и пароль SMTP заполняются вместе';
    }

    if (!in_array((string)$settings['encryption'], SMTP_ENCRYPTIONS, true)) {
        return 'шифрование: допустимо tls, ssl или без шифрования';
    }

    return '';
}

/*
Возвращает пустую строку, если сервер принял письмо,
иначе — причину отказа для лога.
*/
function sendMailViaSmtp(string $to, string $subject, string $body, array $settings): string
{
    $configError = getSmtpConfigError($settings);

    if ($configError !== '') {
        return $configError;
    }

    $autoload = ROOT . 'vendor/autoload.php';

    if (!is_file($autoload)) {
        return 'PHPMailer не установлен — выполните composer install';
    }

    require_once $autoload;

    $mailer = new PHPMailer(true);

    try {
        $mailer->isSMTP();
        $mailer->Host       = (string)$settings['host'];
        $mailer->Port       = (int)$settings['port'];
        $mailer->Timeout    = (int)$settings['timeout'];
        $mailer->SMTPSecure = (string)$settings['encryption'];
        // Без шифрования в настройках — не пытаться поднять TLS самому
        // (Mailpit его не умеет).
        $mailer->SMTPAutoTLS = (string)$settings['encryption'] !== '';
        $mailer->SMTPAuth    = (string)$settings['username'] !== '';
        $mailer->Username    = (string)$settings['username'];
        $mailer->Password    = (string)$settings['password'];

        $mailer->CharSet  = PHPMailer::CHARSET_UTF8;
        $mailer->Encoding = PHPMailer::ENCODING_BASE64;
        $mailer->setFrom((string)$settings['from'], APP_NAME);
        $mailer->addAddress($to);
        $mailer->isHTML(false);
        $mailer->Subject = $subject;
        $mailer->Body    = $body;

        $mailer->send();
    } catch (PHPMailerException $exception) {
        return $mailer->ErrorInfo !== '' ? $mailer->ErrorInfo : $exception->getMessage();
    }

    return '';
}
