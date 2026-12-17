# .gitignore — что не попадает в git и почему

Репозиторий проекта обычно живёт локально и на своём сервере
(`.docs/app/git-deploy.md`), но `.gitignore` написан так, будто его
могут выложить публично: секрет, однажды попавший в коммит, остаётся
в истории навсегда, даже если файл потом удалить.

Проверить, игнорируется ли файл и каким правилом:

```bash
git check-ignore -v config/local.php
```

---

## Разделы

| Раздел | Что закрыто | Почему |
|---|---|---|
| Секреты и локальные настройки | `config/local.php`, `config/secrets.php`, `.env` и `.env.*` | ключи `SERVER_CHECK_KEY`, `MIGRATE_KEY`, адрес сайта, всё, что отличается между локалкой и сервером. Шаблоны `config/local.example.php`, `.env.example`, `.env.dist` — в git |
| Ключи и сертификаты | `*.pem`, `*.key`, `*.ppk`, `*.p12`, `*.pfx`, `*.jks`, `id_rsa*`, `id_ed25519*`, `id_ecdsa*` | SSH-ключ выкладки создаётся в `~/.ssh/` (`/deploy-init`), но копия в папке проекта — частая случайность |
| Пароли и токены инструментов | `.htpasswd`, `auth.json` (Composer), `.npmrc`, `.netrc`, `.pgpass` | в них лежат токены и пароли в открытом виде |
| FTP/SFTP-плагины редакторов | `sftp-config.json`, `.ftpconfig`, `.ftpquota`, `deployment.xml` | там пароль сервера для ручной выкладки |
| Базы данных | `*.sqlite`, `*.sqlite3`, `*.db` и их `-shm`, `-wal`, `-journal`; дампы `/*.sql` в корне | у каждой установки своя база с хешами паролей и настройками почты; схема — в `database/migrations/` и `database/schema.sql`, они в git |
| Загрузки | `uploads/*`, кроме `.gitkeep` и `.htaccess` | файлы пользователей живут на сервере; `.htaccess` запрещает выполнять скрипты в папке |
| Хранилище | всё внутри `storage/`, кроме `.gitkeep` и `.htaccess` в любой её папке | логи, письма со ссылками сброса пароля, резервные копии, временные файлы. Правило общее: новая папка в `storage/` закрыта сразу |
| Архивы и копии | `*.zip`, `*.tar*`, `*.tgz`, `*.gz`, `*.7z`, `*.rar`, `*.bak*`, `*.orig`, `*.old`, `*.tmp`, `*.swp`, `*~` | выгрузки сайта и базы, копии перед правкой (`database.sqlite.bak-…`) |
| Логи | `*.log`, `error_log` | `error_log` — так PHP на виртуальном хостинге пишет ошибки в папку скрипта |
| Зависимости | `/vendor/`, `composer.phar`, `node_modules/` | ставятся `composer install`; `composer.lock` — в git |
| Инструменты проверки | кэши PHPUnit, PHP-CS-Fixer, PHPStan, `/coverage/`, `.playwright-cli/`, `.playwright-mcp/`, `playwright-report/`, `test-results/` | снимки страниц и отчёты браузерных проверок агентов |
| Личные настройки агентов | `.claude/settings.local.json`, `CLAUDE.local.md` | личные разрешения и заметки; общие `.claude/settings.json`, команды и skills — в git |
| ОС и редакторы | `.DS_Store`, `Thumbs.db`, `desktop.ini`, `.idea/`, `.vscode/`, `.fleet/`, `.history/`… | мусор системы и личные настройки редактора |

---

## Что намеренно остаётся в git

- `composer.lock` — фиксирует версии библиотек для сервера.
- `database/migrations/`, `database/schema.sql`, `database/seeds/` — схема
  и демо-контент, база собирается из них (`php migrate.php`).
- `config/local.example.php` — шаблон локальных настроек без значений.
- `uploads/.htaccess`, `storage/**/.htaccess` — защита папок от веба.
- Отчёты `seo-audit-*.md` в корне и `.docs/security/` — история аудитов.
  На сервер они не выкладываются (`deploy/ignore`).

---

## Если секрет уже попал в коммит

`.gitignore` не убирает файлы, которые git уже отслеживает.

1. Убрать файл из индекса, оставив на диске: `git rm --cached config/local.php`
   и закоммитить.
2. **Сменить сам секрет** — ключ, пароль, токен: он остаётся в истории
   и в каждой копии репозитория, включая bare-репозиторий на сервере.
3. Проверить, что ничего не осталось: `git ls-files | grep -E 'local\.php|\.env|\.sqlite|\.pem|\.key'`.

---

## Новый тип файла

Появился инструмент, который кладёт в проект файлы с паролями, кэшем
или данными, — правило в `.gitignore` в том же таске, а если такие файлы
не нужны на сайте — ещё и строка в `deploy/ignore`.
