# Database Schema

Структура БД проекта: что за таблицы, что значат колонки, как они связаны.
Документ обновляется при **каждом** изменении схемы.

СУБД — SQLite, доступ — только через PDO (`getDB()` из `app/core/db.php`).
Схема создаётся и изменяется **только миграциями** из `database/migrations/`.
Приложение схему не трогает: `getDB()` подключается и проверяет, что все файлы
миграций записаны в таблице `schema_migrations` — если нет, запрос падает
с сообщением «Схема базы устарела».

## Три файла про схему, не перепутать

| Файл | Что это | Кто правит |
|---|---|---|
| `database/migrations/*` | источник схемы: из них база и собирается | разработчик, по файлу на изменение |
| `database/schema.sql` | дамп фактической структуры, чтобы видеть её целиком | никто, выгружается `php bin/dump-schema.php` |
| этот документ | смысл таблиц и колонок, чего в SQL не выразить | разработчик, в том же таске |

---

## Соглашения

- Имя таблицы — множественное число, snake_case: `posts`, `page_comments`
- Первичный ключ — `id INTEGER PRIMARY KEY AUTOINCREMENT`
- Внешний ключ — `{сущность}_id` c `REFERENCES {таблица}(id)`
- Даты — `TEXT NOT NULL DEFAULT (datetime('now'))`, формат `YYYY-MM-DD HH:MM:SS`
- Булевы значения — `INTEGER NOT NULL DEFAULT 0` (0/1)
- Строковые поля — `NOT NULL DEFAULT ''`, а не `NULL`
- Перечисления — `TEXT` + `CHECK (col IN (...))`
- Индексы — на каждый внешний ключ и на колонки, по которым идёт частая сортировка

---

## Как менять схему

Любое изменение — новый файл в `database/migrations/`. Уже применённые файлы
не правятся: на вашей машине они накатились, на сервере накатятся в новой
редакции, и базы разойдутся. Правка применённого файла подсвечивается
раннером как `[ИЗМЕНЕНА]`.

**Имя файла** — `YYYY_MM_DD_HHMMSS_описание.sql` или `.php`, например
`2026_01_15_143000_add_post_cover.sql`. Порядок применения — сортировка
по имени, поэтому дата в начале обязательна. Время отличает два файла,
созданных в один день в разных ветках.

**Новая таблица, новая колонка, индекс** — обычный SQL в `.sql`-файле.
`CREATE TABLE IF NOT EXISTS` больше не нужен: миграция выполняется один раз.

**Изменение данных** (бэкфилл, переименование значений), если его нельзя
выразить одним `UPDATE`, — `.php`-файл, возвращающий функцию:

```php
<?php

return function (PDO $pdo): void {
    // любые запросы через $pdo
};
```

**Операции, которые не работают в транзакции** — `PRAGMA foreign_keys`,
`VACUUM`, перестроение таблицы в SQLite (создать новую → перелить → удалить →
переименовать, потому что `DROP COLUMN` и смена `CHECK` в SQLite недоступны).
Такому файлу нужна первая строка `-- no-transaction`: раннер не откроет
транзакцию, и миграция отвечает за согласованность сама.

**Накатить** — `php migrate.php` (локально) или `/migrate.php?key=КЛЮЧ`
(на сервере, см. `.docs/app/deployment.md`). `php migrate.php --status`
покажет, что будет применено, ничего не выполняя.

После любого изменения — обновить этот файл и перевыгрузить дамп:
`php bin/dump-schema.php`.

---

## Файл базы и демо-контент

Рабочая база `database/database.sqlite` в git **не попадает** — она в `.gitignore`
вместе с `-wal`, `-shm` и копиями `*.bak*`. На сервер переносится руками
(см. `.docs/app/deployment.md`), в репозитории её заменяют два текстовых
источника:

| Что | Где | Когда выполняется |
|---|---|---|
| Схема | `database/migrations/*.sql` | `php migrate.php` или `/migrate.php?key=КЛЮЧ` |
| Первый админ | `database/migrations/2026_09_20_000100_seed_initial_admin.php` | там же, один раз и только если `users` пуста |
| Демо-контент | `database/seeds/demo-posts.php`, `database/seeds/demo-pages.php` | только вручную: `php bin/seed.php` |

Демо-сид автоматически не запускается нигде — иначе демо-записи блога
и страниц появились бы на боевом сайте при первом же запросе к нему. Скрипт
работает только из консоли (`PHP_SAPI`), повторный запуск ничего не дублирует
(сверка по `slug`), а при посторонних записях в таблице пропускает эту
сущность целиком и не пишет по ней ничего.

Обложек в сиде нет намеренно: картинка потянула бы бинарники в репозиторий,
строки в `files` и ссылки в `FILE_REFERENCES`.

Новая демо-сущность — новый файл в `database/seeds/` и строка в массиве
`$entities` в `bin/seed.php`.

---

## Таблицы

### `posts` — референс-сущность

Пример, по которому строятся остальные таблицы. Удалить при старте
реального проекта.

| Колонка | Тип | Описание |
|---|---|---|
| `id` | INTEGER PK | |
| `title` | TEXT NOT NULL | Заголовок |
| `slug` | TEXT NOT NULL UNIQUE | Адрес: `/blog/{slug}` |
| `excerpt` | TEXT NOT NULL DEFAULT '' | Краткое описание |
| `content` | TEXT NOT NULL DEFAULT '' | Текст |
| `status` | TEXT NOT NULL DEFAULT 'draft' | `draft` \| `published` |
| `position` | INTEGER NOT NULL DEFAULT 1 | Порядок сортировки |
| `cover_file_id` | INTEGER NULL → `files(id)` ON DELETE SET NULL | Обложка; NULL — без обложки |
| `created_at` | TEXT NOT NULL | |
| `updated_at` | TEXT NOT NULL | |

Индексы: `idx_posts_status (status, position)`

---

### `pages` — статические страницы

Политика конфиденциальности, обработка персональных данных и подобные
тексты, которые живут отдельно от блога. Набор колонок повторяет `posts`,
отличается адрес: `/pages/{slug}`. Сортировка списка — `position`, затем
заголовок по алфавиту.

| Колонка | Тип | Описание |
|---|---|---|
| `id` | INTEGER PK | |
| `title` | TEXT NOT NULL | Заголовок |
| `slug` | TEXT NOT NULL UNIQUE | Адрес: `/pages/{slug}` |
| `excerpt` | TEXT NOT NULL DEFAULT '' | Краткое описание, оно же `description` страницы |
| `content` | TEXT NOT NULL DEFAULT '' | Текст |
| `status` | TEXT NOT NULL DEFAULT 'draft' | `draft` \| `published` |
| `position` | INTEGER NOT NULL DEFAULT 1 | Порядок сортировки |
| `cover_file_id` | INTEGER NULL → `files(id)` ON DELETE SET NULL | Обложка; NULL — без обложки |
| `created_at` | TEXT NOT NULL | |
| `updated_at` | TEXT NOT NULL | |

Индексы: `idx_pages_status (status, position)`

---

### `files` — загруженные файлы

Общий учёт загрузок всех модулей; его показывает файловый менеджер `/admin/files`
(`.docs/modules/file-manager.md`). Какие колонки сущностей ссылаются на `files.id`,
записано в реестре `FILE_REFERENCES` (`config/files.php`), отдельной таблицы связей нет.
Одна строка — один загруженный исходник со всеми нарезанными версиями.
Пишет сервис `app/services/images.php`, описание — `.docs/modules/images.md`.

| Колонка | Тип | Описание |
|---|---|---|
| `id` | INTEGER PK | |
| `module` | TEXT NOT NULL | Раздел, для которого загружен: `blog`, `pages` |
| `preset` | TEXT NOT NULL DEFAULT '' | Пресет из `config/images.php`: `post_cover`, `page_cover` |
| `original_name` | TEXT NOT NULL DEFAULT '' | Имя файла у пользователя |
| `mime_type` | TEXT NOT NULL | Формат загруженного исходника: `image/jpeg` \| `image/png` \| `image/webp`. Версии всегда WebP |
| `stored_bytes` | INTEGER NOT NULL DEFAULT 0 | Суммарный вес всех версий на диске |
| `variants` | TEXT NOT NULL DEFAULT '{}' | JSON: версия → размер и пути файлов по плотностям |
| `uploaded_by` | INTEGER NULL → `users(id)` ON DELETE SET NULL | Кто загрузил |
| `created_at` | TEXT NOT NULL | Дата загрузки (UTC) |

Индексы: `idx_files_module (module, created_at)`

---

### `users` — пользователи (модуль входа)

Остаётся в проекте. Первый админ создаётся миграцией
`2026_09_20_000100_seed_initial_admin.php` из констант `ADMIN_INITIAL_*`
(`config/app.php`) — один раз и только если таблица пуста.

| Колонка | Тип | Описание |
|---|---|---|
| `id` | INTEGER PK | |
| `email` | TEXT NOT NULL UNIQUE | В нижнем регистре |
| `password_hash` | TEXT NOT NULL | `password_hash()`, `PASSWORD_DEFAULT` |
| `role` | TEXT NOT NULL DEFAULT 'admin' | `admin` \| `user` |
| `created_at` | TEXT NOT NULL | |
| `updated_at` | TEXT NOT NULL | |

### `password_resets` — ссылки сброса пароля

| Колонка | Тип | Описание |
|---|---|---|
| `id` | INTEGER PK | |
| `user_id` | INTEGER NOT NULL | → `users.id`, `ON DELETE CASCADE` |
| `token_hash` | TEXT NOT NULL UNIQUE | SHA-256 от токена из письма |
| `expires_at` | TEXT NOT NULL | UTC, `created_at + 60 минут` |
| `used_at` | TEXT NOT NULL DEFAULT '' | Пусто — ссылка не использована |
| `created_at` | TEXT NOT NULL | |

Индексы: `idx_password_resets_user (user_id)`

### `login_attempts` — неудачные попытки входа

| Колонка | Тип | Описание |
|---|---|---|
| `id` | INTEGER PK | |
| `email` | TEXT NOT NULL | Введённый email, в нижнем регистре |
| `ip` | TEXT NOT NULL | `REMOTE_ADDR` |
| `created_at` | TEXT NOT NULL | UTC |

Индексы: `idx_login_attempts_lookup (email, ip, created_at)`.
Записи старше суток удаляются при каждой новой неудачной попытке.

### `settings` — настройки, редактируемые из админки

| Колонка | Тип | Описание |
|---|---|---|
| `key` | TEXT PK | Ключ вида `раздел.имя`, например `mail.smtp_host` |
| `value` | TEXT NOT NULL DEFAULT '' | Значение строкой; типы разбирает сервис раздела |
| `updated_at` | TEXT NOT NULL | UTC, обновляется при каждой записи |

Плоское хранилище «ключ → строка», без схемы на каждое значение.
Смысл ключей знает не модель (`app/models/settings.php`), а сервис
раздела: сейчас это `app/services/mail-settings.php`, ключи `mail.*`
(см. `.docs/integrations/smtp.md`).

Пустой раздел означает «настройки ещё не задавали»: работают умолчания
из `config/`, для почты это выключенный транспорт.

Настройки почты хранятся только здесь — файлов-дублёров у них нет.
Пароль SMTP лежит в открытом виде; защита — закрытый `.htaccess`
доступ к файлу базы. Копия базы (бэкап, выгрузка на локалку) уносит
с собой и пароль, и рабочий почтовый сервер.

---

## Связи

```
files  1 ── n posts             posts.cover_file_id → files.id      ON DELETE SET NULL
users  1 ── n files             files.uploaded_by   → users.id      ON DELETE SET NULL
users  1 ── n password_resets   password_resets.user_id → users.id  ON DELETE CASCADE
```

`login_attempts` и `settings` ни с чем не связаны: первая пишет email строкой,
а не ссылкой на `users` (попытки входа бывают и под несуществующим адресом),
вторая — плоское хранилище «ключ → строка».

Связь «сущность → файл» внешним ключом не исчерпывается: каждая такая колонка
дополнительно перечисляется в реестре `FILE_REFERENCES` (`config/files.php`),
иначе файловый менеджер сочтёт файл неиспользуемым и разрешит удалить.

---

## Таблица schema_migrations

Служебная таблица раннера миграций. К данным проекта отношения не имеет,
поэтому вынесена из раздела «Таблицы».

| Колонка | Тип | Назначение |
|---|---|---|
| `filename` | `TEXT PRIMARY KEY` | имя применённого файла миграции |
| `checksum` | `TEXT` | sha256 содержимого на момент применения |
| `applied_at` | `TEXT` | когда применена |

На базе, которая уже содержит схему (перенесена с рабочего сервера, отдана
разработчику готовой), файлы отмечаются применёнными без выполнения:
`php migrate.php --baseline`. Делается один раз.
