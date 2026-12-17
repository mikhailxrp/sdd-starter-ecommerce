# Модуль: требования к серверу и страница «Сервер»

## Назначение

Показывает в админке, подходит ли PHP сервера под проект: версию PHP
и каждое нужное проекту расширение со статусом и пояснением, зачем
оно нужно. Проверяются только требования проекта, а не всё, что
установлено в PHP.

| Статус | Цвет | Когда |
|---|---|---|
| В порядке | зелёный (акцент) | требование выполнено |
| Есть замечание | жёлтый (`--color-warning`) | нет рекомендуемого расширения; OPcache установлен, но выключен |
| Не работает | красный (`--color-danger`) | PHP ниже нужной версии; нет обязательного расширения; GD собран без JPEG, PNG или WebP; SQLite старше 3.7 |

Цвет — не единственный носитель смысла: у точки всегда есть подпись,
под ней — подробность (версия GD, SQLite, OpenSSL; «Не установлено»).

Страница проверяет PHP, который обслуживает сайт. У консольного PHP
может быть свой `php.ini` и другой набор расширений, поэтому
`php -m` в SSH не заменяет эту страницу.

## Где подключён

| Место | Что делает |
|---|---|
| `/admin/system` | страница «Сервер», пункт в шапке админки |
| `app/controllers/admin/index.php` | маршрут `system` |
| `templates/admin/partials/header.tpl` | ссылка «Сервер» в навигации |

## Источник требований — только `composer.json`

| Раздел | Что значит | Статус при отсутствии |
|---|---|---|
| `require` → `"php"` | минимальная версия PHP | красный |
| `require` → `"ext-…"` | обязательные расширения | красный |
| `composer.lock` → `require` пакетов | расширения, нужные библиотекам (`ctype`, `hash` для PHPMailer) | красный |
| `suggest` → `"ext-…": "зачем"` | рекомендуемые расширения | жёлтый |

Сейчас обязательные — `pdo`, `pdo_sqlite`, `gd`, `mbstring`, `openssl`,
`session`, `filter`, `fileinfo` и от PHPMailer `ctype`, `hash`;
рекомендуемые — `exif` (поворот фото по EXIF), OPcache
(`ext-zend-opcache`), `zip` (резервные копии в `/admin/backups`, архив файлов-сирот в `/admin/files/check`).

Тот же список читает автономный `server-check.php`, отдельных списков
в коде нет. Проект начал пользоваться расширением:

- без него проект не работает → `"ext-…": "*"` в `require`,
  затем `composer update --lock`;
- без него работает, но хуже → `"ext-…": "зачем проекту"` в `suggest`;
- подпись «зачем» для страницы — строка в `serverExtensionPurposes()`.
  Без неё расширение всё равно попадёт в отчёт с подписью
  «Указано в composer.json» (или «Нужно пакету …», или текстом из `suggest`).

## Публичный API

`app/services/server-requirements.php`:

```php
getServerRequirementsReport(): array
// [
//   'php'         => строка отчёта о версии PHP,
//   'sapi'        => 'PHP-FPM', 'модуль Apache (mod_php)', …,
//   'required'    => [строка, …],
//   'recommended' => [строка, …],
//   'counts'      => ['ok' => n, 'warn' => n, 'fail' => n],
//   'error'       => '' | 'composer.json не найден или повреждён …',
// ]
// строка: ['name', 'purpose', 'status' => 'ok'|'warn'|'fail', 'detail']

readComposerRequirements(): array      // php, required, recommended из composer.json/.lock
serverExtensionPurposes(): array       // словарь «расширение → зачем проекту»
```

Сервис ничего не пишет и не трогает базу: только читает `composer.json`,
`composer.lock` и состояние PHP. Для SQLite открывает базу в памяти,
чтобы узнать версию библиотеки.

## Файлы

| Файл | Роль |
|---|---|
| `app/services/server-requirements.php` | чтение требований и проверка |
| `app/controllers/admin/system.php` | контроллер страницы |
| `templates/admin/pages/system.tpl` | страница: вердикт и три группы (PHP, обязательные, рекомендуемые) |
| `templates/admin/components/requirement-table.tpl` | таблица группы: модуль, состояние, зачем проекту |
| `assets/css/blocks/requirement-table.css` | надстройка над `.table` |
| `assets/css/blocks/status.css` | модификаторы `status--ok`, `status--warn`, `status--fail` |

## Чем отличается от `server-check.php`

| | `/admin/system` | `server-check.php` |
|---|---|---|
| Доступ | вошедший админ | ключ `SERVER_CHECK_KEY` или консоль |
| Когда работает | приложение уже запустилось | всегда, даже на PHP 5/7 и без `vendor/` |
| Что проверяет | PHP и расширения | ещё настройки PHP, права на папки, запись SQLite, `.htaccess`, SMTP |
| Рецепты исправления | нет | под панель хостинга, VPS и Docker |

Страница — быстрый взгляд из админки; полная проверка хостинга
при выкладке — `server-check.php` (`.docs/app/deployment.md`).

## Ограничения

- Слишком старый PHP (ниже 8.0) страница показать не может: на нём
  приложение не запустится. Для этого — `server-check.php`.
- Если не хватает расширения, без которого не стартует само
  приложение (`pdo_sqlite`, `session`), админка не откроется — тоже
  `server-check.php`.
