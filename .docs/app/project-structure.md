# Project Structure

Карта директорий проекта. Если непонятно, куда положить файл или где искать
существующую логику — сначала сюда.

---

## Дерево

```
project/
│
├── index.php                    ← единая точка входа, все запросы идут сюда
├── .htaccess                    ← rewrite на index.php, запрет доступа к служебным файлам
├── .user.ini                    ← настройки PHP для PHP-FPM/CGI (пара к php_value в .htaccess)
├── server-check.php             ← проверка сервера перед запуском, закрыта ключом (.docs/app/deployment.md)
├── migrate.php                  ← накатывание миграций схемы БД, закрыто ключом (.docs/app/deployment.md)
├── .editorconfig                ← отступы и переносы строк
├── CLAUDE.md                    ← правила проекта, читаются агентом каждую сессию
├── seo-audit-ГГГГ-ММ-ДД.md      ← отчёты /seo-audit с чек-листом (появляются после аудита, на сервер не выкладываются)
├── composer.json / .lock        ← PHP-зависимости (PHPMailer) и требования к серверу (php, ext-*); vendor/ ставится composer install, не в git
│
├── app/                         ← вся серверная логика
│   ├── core/                    ← ядро
│   │   ├── router.php           ← parseRoute(): URL → массив сегментов
│   │   ├── db.php               ← getDB(): singleton PDO-подключения, closeDB()
│   │   ├── migrations.php       ← применение миграций: общее для migrate.php и восстановления копий
│   │   ├── renderer.php         ← renderTemplate(): рендер .tpl
│   │   ├── helpers.php          ← e(), asset(), redirectTo(), CSRF, flash, 404
│   │   ├── error-logger.php     ← перехват ошибок и запись в storage/logs/
│   │   └── auth.php             ← сессия входа, requireAuth() / requireAdmin()
│   ├── controllers/             ← один файл — одно действие
│   ├── models/                  ← один файл на сущность, только SQL
│   ├── services/                ← загрузка файлов, email, внешние API
│   ├── validators/              ← один файл на сущность, {Сущность}Validator.php
│   └── helpers/                 ← утилиты представления и мелкие функции
│
├── config/
│   ├── app.php                  ← ROOT, HOST, APP_NAME, session_start()
│   ├── database.php             ← DB_PATH и MIGRATIONS_DIR, схема — в миграциях
│   ├── routes.php               ← карта маршрутов: URL → файл контроллера
│   ├── mail.php                 ← почта: транспорт вкл/выкл, SMTP по умолчанию
│   ├── images.php               ← изображения: форматы, лимиты, сжатие, пресеты версий
│   ├── files.php                ← реестр ссылок на файлы FILE_REFERENCES (файловый менеджер)
│   ├── backups.php              ← резервные копии: папки, формат, допустимые файлы, пределы
│   ├── logs.php                 ← журнал ошибок в админке: папка логов, предел просмотра, записей на странице
│   ├── local.example.php        ← шаблон local.php
│   └── local.php                ← локальные настройки и пароли, не в git
│
├── bin/
│   ├── seed.php                 ← наполнение пустой базы демо-контентом, запуск вручную
│   └── dump-schema.php          ← выгрузка фактической структуры БД в database/schema.sql
│
├── database/
│   ├── database.sqlite          ← файл БД, создаётся миграциями, в git не хранится
│   ├── migrations/              ← миграции схемы и данных, .sql и .php, в git
│   ├── schema.sql               ← дамп фактической структуры, машинный, не править руками
│   └── seeds/                   ← демо-контент для пустой базы, текстом и в git
│
├── assets/                      ← фронтенд-статика
│   ├── css/
│   │   ├── main.css             ← единственная точка сборки, только @import
│   │   ├── base/                ← vars.css, reset.css, base.css
│   │   ├── layouts/             ← сетки и контейнеры
│   │   ├── blocks/              ← BEM-блоки, один файл на блок
│   │   ├── sections/            ← стили конкретных страниц
│   │   └── utils/               ← утилитарные классы
│   ├── favicon/                 ← favicon.svg и apple-touch-icon.png, подключаются в обоих head.tpl
│   ├── js/
│   │   ├── main.js              ← точка входа: только импорты и вызовы init-функций
│   │   ├── modules/             ← один файл на модуль, экспортирует init-функцию
│   │   └── vendor/              ← сторонние библиотеки, скачанные локально (не CDN)
│   ├── img/                     ← растровые изображения
│   └── icons/                   ← SVG-иконки
│
├── templates/                   ← .tpl, только отображение
│   ├── partials/                ← head, header, footer публичной части
│   ├── components/              ← переиспользуемые UI-блоки публичной части
│   ├── pages/                   ← страницы публичной части
│   └── admin/                   ← ВСЕ шаблоны админки, только здесь
│       ├── partials/            ← head, header, sidebar админки
│       ├── components/          ← переиспользуемые блоки админки
│       └── pages/               ← страницы админки
│
├── uploads/                     ← файлы, загруженные пользователями (не в git)
├── storage/
│   ├── logs/                    ← логи ошибок errors-ГГГГ-ММ-ДД.log, читаются в /admin/logs
│   ├── cache/                   ← кеш
│   ├── temp/                    ← временные файлы
│   └── mail-log/                ← копия каждого письма + итог отправки
│
├── prototypes/                  ← статические HTML-прототипы страниц и дизайн-система
│
├── _phases/                     ← планы фаз разработки
│   ├── _process.md              ← цикл разработки (какие команды в каком порядке)
│   ├── _draft.md                ← черновик идей для будущих фаз
│   └── done/                    ← завершённые фазы и отчёты по ним
│
└── .docs/                       ← документация проекта
    ├── app/                     ← техническая документация приложения
    │   ├── ARCHITECTURE.md      ← главный документ: правила PHP-архитектуры
    │   ├── project-structure.md ← этот файл
    │   ├── architecture-rules.md
    │   ├── tech-stack.md
    │   ├── code-style.md
    │   ├── controllers.md, models.md, templates.md, router.md
    │   ├── database-schema.md   ← таблицы, колонки, связи
    │   ├── security-rules.md
    │   ├── logger.md, mail-logger.md, htaccess.md, gitignore-info.md
    ├── specs/                   ← спецификации по языкам
    │   ├── php.md, html.md, css.md, js.md
    │   ├── css-component-vars.md
    │   └── theming.md
    ├── ai-rules/                ← правила поведения AI-агента
    ├── product/                 ← продуктовые документы
    │   ├── product-overview.md, features.md, users.md
    │   ├── dod-global.md        ← глобальный definition of done
    │   ├── prototype-map.md     ← карта прототипов
    │   └── logic/               ← бизнес-логика: сценарии продукта
    ├── modules/                 ← описания модулей проекта
    ├── integrations/            ← описания внешних интеграций
    ├── security/                ← отчёты /security-audit: audit-ГГГГ-ММ-ДД.md с чек-листом
    ├── design/
    │   ├── direction.md         ← дизайн-направление
    │   ├── system/              ← дизайн-система в JSON
    │   └── refs/                ← референсы
    └── dev-log.md               ← журнал разработки
```

---

## Ответственность слоёв

### `index.php`
Единая точка входа. Подключает конфиг, ядро и карту маршрутов.
Бизнес-логики не содержит. Порядок подключений менять нельзя:
`config/app.php` определяет `ROOT`, от которого идут все остальные пути.

### `app/core/`
Инфраструктура: разбор URL, подключение к БД, рендер шаблонов, общие хелперы,
логирование ошибок. Не знает ни о каких сущностях проекта.

### `app/controllers/`
Принимают запрос, вызывают валидатор и модель, отдают данные в шаблон
или делают редирект. SQL не содержат. Один файл — одно действие.

### `app/models/`
Работа с БД. Только SQL через PDO с параметрами. Возвращают данные,
не рендерят HTML, не делают редиректов, не вызывают сервисы.

### `app/services/`
Инфраструктурная логика, переиспользуемая несколькими контроллерами:
загрузка и обработка файлов, отправка писем, работа с внешними API.

### `app/validators/`
Проверяют входные данные, возвращают массив ошибок. В БД не пишут.

### `templates/`
Только отображение. Без SQL, без бизнес-логики, без редиректов.
Весь вывод строк — через `e()`.

Шаблоны админки — **всегда** в `templates/admin/{partials,components,pages}/`,
публичные — в `templates/{partials,components,pages}/`. Не смешивать
(подробнее — `.docs/app/ARCHITECTURE.md`).

### `config/`
`app.php` — константы окружения. `database.php` — схема БД.
`routes.php` — сопоставление URL и файлов контроллеров.
`mail.php` — почта и SMTP по умолчанию; `local.php` (не в git) перекрывает
его константы и хранит пароли, шаблон — `local.example.php`.
`images.php` — настройки загрузки изображений и пресеты версий
(см. `.docs/modules/images.md`).
`files.php` — реестр `FILE_REFERENCES`: какие колонки сущностей ссылаются
на `files.id` (см. `.docs/modules/file-manager.md`).
`backups.php` — резервные копии: папка `storage/backups/`, допустимые
файлы в архиве, пределы (см. `.docs/modules/backups.md`).
`logs.php` — журнал ошибок в админке: папка `storage/logs/`, сколько
читать для просмотра, записей на странице (см. `.docs/modules/error-logs.md`).

---

## Правила размещения файлов

| Что добавляем | Куда |
|---|---|
| Новую публичную страницу | `templates/pages/` + контроллер в `app/controllers/` + запись в `config/routes.php` |
| Новую страницу админки | `templates/admin/pages/` + контроллер в `app/controllers/admin/` + запись в `config/routes.php` |
| Новый сценарий бизнес-логики | `.docs/product/logic/` + строка в таблице «Бизнес-логика» в `CLAUDE.md` |
| Новый модуль | `.docs/modules/` + строка в таблице «Модули» в `CLAUDE.md` |
| Новую внешнюю интеграцию | `.docs/integrations/` + строка в таблице «Интеграции» в `CLAUDE.md` |
| Новую сущность | таблица в `config/database.php`, модель в `app/models/`, валидатор в `app/validators/` |
| Новый BEM-блок | `assets/css/blocks/{block}.css` + `@import` в `main.css` |
| Стили конкретной страницы | `assets/css/sections/{page}.css` |
| Новый JS-модуль | `assets/js/modules/{module}.js` + импорт и вызов в `main.js` |
| Стороннюю JS-библиотеку | скачать в `assets/js/vendor/`, подключать локально (не CDN) |
| Загрузку файлов | сервис в `app/services/`, файлы — в `uploads/` |
| Новый вид изображений | пресет в `config/images.php`, загрузка через `app/services/images.php` (`.docs/modules/images.md`) |
| Новую колонку-ссылку на `files` | строка в `FILE_REFERENCES` (`config/files.php`) — иначе файловый менеджер сочтёт файл неиспользуемым |
