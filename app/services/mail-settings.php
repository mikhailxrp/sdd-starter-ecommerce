<?php

/*
Действующие настройки почты.

Источник один — таблица settings, раздел /admin/smtp. Пока в ней пусто,
работают умолчания MAIL_DEFAULTS из config/mail.php: отправка выключена,
письма только в storage/mail-log/. Файлы конфигурации почтой не управляют.

Сценарий и поля — .docs/integrations/smtp.md.
*/

require_once ROOT . 'app/models/settings.php';

const MAIL_SETTINGS_PREFIX = 'mail.';

/*
Ключ в settings → ключ в массиве настроек. Порядок — порядок полей формы.
*/
function mailSettingsMap(): array
{
    return [
        'mail.transport_enabled' => 'transport_enabled',
        'mail.from'              => 'from',
        'mail.smtp_host'         => 'host',
        'mail.smtp_port'         => 'port',
        'mail.smtp_encryption'   => 'encryption',
        'mail.smtp_username'     => 'username',
        'mail.smtp_password'     => 'password',
        'mail.smtp_timeout'      => 'timeout',
    ];
}

/*
С чего начинает проект, в котором почту ещё не настраивали.
*/
function mailSettingsDefaults(): array
{
    return MAIL_DEFAULTS;
}

/*
Что сейчас реально используется при отправке письма.
Читается один раз за запрос.
*/
function mailSettings(): array
{
    static $settings = null;

    if ($settings !== null) {
        return $settings;
    }

    $stored   = getSettingsByPrefix(MAIL_SETTINGS_PREFIX);
    $settings = mailSettingsDefaults();

    foreach (mailSettingsMap() as $key => $field) {
        if (!isset($stored[$key])) {
            continue;
        }

        $settings[$field] = match ($field) {
            'transport_enabled' => $stored[$key] === '1',
            'port', 'timeout'   => (int)$stored[$key],
            default             => (string)$stored[$key],
        };
    }

    return $settings;
}

/*
Сохранение формы раздела. На вход — готовый массив настроек
в том же виде, что возвращает mailSettings().
*/
function saveMailSettings(array $settings): void
{
    $values = [];

    foreach (mailSettingsMap() as $key => $field) {
        $value = $settings[$field] ?? '';

        $values[$key] = match ($field) {
            'transport_enabled' => $value ? '1' : '0',
            'port', 'timeout'   => (string)(int)$value,
            default             => (string)$value,
        };
    }

    saveSettings($values);
}
