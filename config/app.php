<?php

/*
Базовая конфигурация приложения.

ROOT — абсолютный путь к корню проекта, используется для файловых путей
       (require, file_exists, пути к загрузкам).
HOST — URL сайта с завершающим слэшем, используется для всех ссылок в коде.

Правило: пути к файлам — только от ROOT, ссылки — только от HOST.
Ни один путь и ни одна ссылка не пишутся в коде вручную.
*/

/*
Email и пароль админа (главного админа) при создании проекта. Тестовые данные.
email: admin@site.com
password: 123456

Админ создаётся из этих констант один раз — при первом обращении к БД,
пока таблица users пуста (см. config/database.php). Дальше пароль живёт
только в БД в виде хеша: правка констант на существующего админа не влияет.
Сменить пароль — в админке (/admin/password) или через «Забыли пароль?».
*/
define('ADMIN_INITIAL_EMAIL', 'admin@site.com');
define('ADMIN_INITIAL_PASSWORD', '123456');

define('ROOT', dirname(__DIR__) . '/');
define('HOST', (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/');

/*
Адрес сайта для ссылок в письмах (сброс пароля и т. п.) — siteUrl()
в app/core/helpers.php. Задаётся константой SITE_URL в config/local.php:
у локалки и сервера он свой, а этот файл общий и лежит в git.
Без SITE_URL берётся HOST — только для локальной разработки: HOST
собирается из заголовка Host запроса, его может подменить кто угодно,
и письмо сброса увело бы токен на чужой домен.
*/

// Название проекта — выводится в <title> и в шапке.
define('APP_NAME', 'Новый проект');

// Символ валюты для formatPrice(). Префикс APP_ обязателен: CURRENCY_SYMBOL —
// встроенная константа PHP (nl_langinfo), define() с этим именем не срабатывает.
define('APP_CURRENCY_SYMBOL', '₽');

// Сессия хранит вход админа: cookie недоступна из JS, не уходит
// с чужих сайтов при POST и по HTTPS передаётся только по HTTPS.
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
]);
session_start();
