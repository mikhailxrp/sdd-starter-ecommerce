<?php

/*
Требования проекта к PHP и их проверка на текущем сервере.
Описание модуля — .docs/modules/server-requirements.md.

Источник требований один — composer.json:
  "php"            — минимальная версия PHP;
  "require" ext-*  — обязательные расширения, без них проект не работает;
  "suggest" ext-*  — рекомендуемые, без них работает, но хуже;
плюс ext-*, которые требуют сами пакеты из composer.lock (PHPMailer).
Тот же список читает автономный server-check.php — отдельных списков нет.

Здесь только словарь «зачем проекту это расширение» — для подписи
в отчёте. Новое расширение без подписи всё равно попадёт в отчёт.

Проверяется PHP, который обслуживает сайт: у консольного PHP может быть
свой php.ini и свой набор расширений.
*/

const SERVER_STATUS_OK   = 'ok';
const SERVER_STATUS_WARN = 'warn';
const SERVER_STATUS_FAIL = 'fail';

// WAL-режим базы (app/core/db.php) появился в SQLite 3.7.0.
const SERVER_SQLITE_MIN_VERSION = '3.7.0';

/*
Зачем проекту расширение — подпись в отчёте. Ключ — имя расширения
в нижнем регистре, как в composer.json без префикса ext-.
*/
function serverExtensionPurposes(): array
{
    return [
        'pdo'          => 'Доступ к базе данных из моделей',
        'pdo_sqlite'   => 'Драйвер SQLite: в ней хранятся все данные сайта',
        'gd'           => 'Обработка загруженных изображений: обрезка, версии 1x/2x, сохранение в WebP',
        'mbstring'     => 'Работа с русским текстом: длина, обрезка, регистр',
        'openssl'      => 'Шифрованное соединение с почтовым сервером',
        'session'      => 'Вход в админку и защита форм от подделки запросов',
        'filter'       => 'Проверка email в формах',
        'fileinfo'     => 'Определение типа загруженного файла по содержимому',
        'ctype'        => 'Нужно PHPMailer для отправки писем',
        'hash'         => 'Нужно PHPMailer для отправки писем',
        'exif'         => 'Поворот фото с телефона при загрузке, без него снимок может лечь боком',
        'zend-opcache' => 'Кэш скомпилированного кода, ускоряет PHP в разы',
        'zip'          => 'Резервные копии сайта и выгрузка файлов-сирот архивом',
    ];
}

/*
Полный отчёт для страницы /admin/system.

    [
        'php'         => строка отчёта о версии PHP,
        'sapi'        => как PHP подключён к веб-серверу,
        'required'    => [строка, …],
        'recommended' => [строка, …],
        'counts'      => ['ok' => n, 'warn' => n, 'fail' => n],
        'error'       => '' или почему не удалось прочитать требования,
    ]

Строка отчёта: name, purpose, status (SERVER_STATUS_*), detail.
*/
function getServerRequirementsReport(): array
{
    $requirements = readComposerRequirements();
    $purposes     = serverExtensionPurposes();

    $required = [];

    foreach ($requirements['required'] as $ext => $package) {
        $purpose = $purposes[$ext] ?? ($package === '' ? 'Указано в composer.json' : 'Нужно пакету ' . $package);
        $required[] = checkServerExtension($ext, $purpose, SERVER_STATUS_FAIL);
    }

    $recommended = [];

    foreach ($requirements['recommended'] as $ext => $note) {
        $purpose = $purposes[$ext] ?? ($note !== '' ? $note : 'Указано в composer.json');
        $recommended[] = checkServerExtension($ext, $purpose, SERVER_STATUS_WARN);
    }

    $php    = checkServerPhpVersion($requirements['php']);
    $counts = [SERVER_STATUS_OK => 0, SERVER_STATUS_WARN => 0, SERVER_STATUS_FAIL => 0];

    foreach (array_merge([$php], $required, $recommended) as $row) {
        $counts[$row['status']]++;
    }

    return [
        'php'         => $php,
        'sapi'        => serverSapiLabel(PHP_SAPI),
        'required'    => $required,
        'recommended' => $recommended,
        'counts'      => $counts,
        'error'       => $requirements['error'],
    ];
}

/*
Требования из composer.json и composer.lock.
required:    расширение → '' (из composer.json) или имя пакета, которому оно нужно.
recommended: расширение → пояснение из "suggest".
*/
function readComposerRequirements(): array
{
    $result = ['php' => '', 'required' => [], 'recommended' => [], 'error' => ''];

    $composer = json_decode((string)@file_get_contents(ROOT . 'composer.json'), true);

    if (!is_array($composer)) {
        $result['error'] = 'composer.json не найден или повреждён — сверять не с чем';
        return $result;
    }

    foreach ($composer['require'] ?? [] as $name => $constraint) {
        if ($name === 'php') {
            $result['php'] = (string)$constraint;
        } elseif (str_starts_with($name, 'ext-')) {
            $result['required'][strtolower(substr($name, 4))] = '';
        }
    }

    $lock = json_decode((string)@file_get_contents(ROOT . 'composer.lock'), true);

    foreach ($lock['packages'] ?? [] as $package) {
        foreach ($package['require'] ?? [] as $name => $constraint) {
            $ext = strtolower(substr($name, 4));

            if (str_starts_with($name, 'ext-') && !isset($result['required'][$ext])) {
                $result['required'][$ext] = (string)($package['name'] ?? '');
            }
        }
    }

    foreach ($composer['suggest'] ?? [] as $name => $note) {
        $ext = strtolower(substr($name, 4));

        if (str_starts_with($name, 'ext-') && !isset($result['required'][$ext])) {
            $result['recommended'][$ext] = (string)$note;
        }
    }

    return $result;
}

/*
Версия PHP против ограничения composer: ">=8.0", "^8.1" → нижняя граница.
Без ограничения — просто показываем версию.
*/
function checkServerPhpVersion(string $constraint): array
{
    $row = [
        'name'    => 'PHP',
        'purpose' => 'Язык, на котором написан сайт',
        'status'  => SERVER_STATUS_OK,
        'detail'  => PHP_VERSION,
    ];

    if (!preg_match('/(\d+)\.(\d+)/', $constraint, $match)) {
        return $row;
    }

    $min = $match[1] . '.' . $match[2];
    $row['detail'] = PHP_VERSION . ', нужна ' . $min . ' или новее';

    if (version_compare(PHP_VERSION, $min . '.0', '<')) {
        $row['status'] = SERVER_STATUS_FAIL;
    }

    return $row;
}

/*
Одно расширение. $missingStatus — чем считать отсутствие:
fail для обязательных, warn для рекомендуемых.
У некоторых расширений «загружено» ещё не значит «работает» —
для них отдельная проверка возможностей.
*/
function checkServerExtension(string $ext, string $purpose, string $missingStatus): array
{
    $row = [
        'name'    => $ext === 'zend-opcache' ? 'opcache' : $ext,
        'purpose' => $purpose,
        'status'  => SERVER_STATUS_OK,
        'detail'  => '',
    ];

    if (!serverExtensionLoaded($ext)) {
        $row['status'] = $missingStatus;
        $row['detail'] = 'Не установлено';
        return $row;
    }

    if ($ext === 'gd') {
        return checkServerGd($row);
    }

    if ($ext === 'pdo_sqlite') {
        return checkServerSqlite($row);
    }

    if ($ext === 'zend-opcache') {
        $enabled = filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);

        $row['status'] = $enabled ? SERVER_STATUS_OK : SERVER_STATUS_WARN;
        $row['detail'] = $enabled ? 'Включено' : 'Установлено, но выключено: opcache.enable = 0';
        return $row;
    }

    if ($ext === 'openssl' && defined('OPENSSL_VERSION_TEXT')) {
        $row['detail'] = OPENSSL_VERSION_TEXT;
    }

    return $row;
}

function serverExtensionLoaded(string $ext): bool
{
    if ($ext === 'zend-opcache' || $ext === 'opcache') {
        return extension_loaded('Zend OPcache');
    }

    return extension_loaded($ext);
}

/*
GD собирают и без нужных форматов. Исходники приходят в JPEG, PNG
и WebP, а версии сохраняются только в WebP (config/images.php) —
без любого из трёх загрузка изображений ломается.
*/
function checkServerGd(array $row): array
{
    $gd = gd_info();
    $formats = [
        'JPEG' => !empty($gd['JPEG Support']),
        'PNG'  => !empty($gd['PNG Support']),
        'WebP' => !empty($gd['WebP Support']),
    ];
    $missing = array_keys(array_filter($formats, fn(bool $supported): bool => !$supported));
    $version = 'GD ' . ($gd['GD Version'] ?? '');

    if ($missing === []) {
        $row['detail'] = $version . ', JPEG, PNG и WebP';
        return $row;
    }

    $row['status'] = SERVER_STATUS_FAIL;
    $row['detail'] = $version . ', собрано без ' . implode(', ', $missing);

    return $row;
}

function checkServerSqlite(array $row): array
{
    try {
        $version = (string)(new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn();
    } catch (PDOException $exception) {
        $row['status'] = SERVER_STATUS_FAIL;
        $row['detail'] = 'Драйвер есть, но база не открывается';
        return $row;
    }

    $row['detail'] = 'SQLite ' . $version;

    if (version_compare($version, SERVER_SQLITE_MIN_VERSION, '<')) {
        $row['status'] = SERVER_STATUS_FAIL;
        $row['detail'] .= ', нужна 3.7 или новее';
    }

    return $row;
}

function serverSapiLabel(string $sapi): string
{
    $labels = [
        'apache2handler' => 'модуль Apache (mod_php)',
        'fpm-fcgi'       => 'PHP-FPM',
        'cgi-fcgi'       => 'CGI/FastCGI',
        'litespeed'      => 'LiteSpeed',
        'cli-server'     => 'встроенный сервер php -S',
    ];

    return $labels[$sapi] ?? $sapi;
}
