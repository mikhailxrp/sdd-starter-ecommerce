# Модуль: журнал ошибок в админке

## Назначение

Читать журнал ошибок PHP и сообщений модулей прямо в админке, без SSH
и FTP: список дней, записи за день с поиском и фильтром, группировка
повторов, скачивание и удаление файлов.

Пишет журнал `app/core/error-logger.php` (`.docs/app/logger.md`), этот
модуль его только читает и удаляет.

## Где подключён

| Место | Что делает |
|---|---|
| `/admin/logs` | раздел «Ошибки» в шапке админки |
| `app/controllers/admin/index.php` | маршрут `logs` → под-роутер |
| `index.php` | подключает `config/logs.php` |

## Файлы

| Файл | Роль |
|---|---|
| `config/logs.php` | `ERROR_LOG_DIR`, `ERROR_LOG_VIEW_MAX_BYTES` (2 МБ), `ERROR_LOG_PER_PAGE` (30) |
| `app/services/error-logs.php` | список файлов, разбор записей, фильтр, группировка, удаление, подписи |
| `app/controllers/admin/logs/index.php` | под-роутер |
| `app/controllers/admin/logs/{list,view,download,delete,delete-all}.php` | действия, по файлу на действие |
| `templates/admin/pages/logs/{list,view}.tpl` | список дней и записи дня |
| `assets/css/blocks/log-table.css`, `log-filter.css`, `log-entry.css` | таблица дней, фильтр, записи |
| `assets/css/sections/logs.css` | пояснение над списком, кнопки в шапке дня |
| `storage/logs/.htaccess` | `Require all denied` — вторая линия защиты, если нет `mod_rewrite` |

## Маршруты

| URL | Метод | Действие |
|---|---|---|
| `/admin/logs` | GET | дни с записями: дата, день недели, число записей по важности, размер |
| `/admin/logs/ГГГГ-ММ-ДД` | GET | записи дня; `?severity=`, `?q=`, `?view=all`, `?page=` |
| `/admin/logs/ГГГГ-ММ-ДД/download` | GET | файл целиком, `text/plain`, `attachment` |
| `/admin/logs/ГГГГ-ММ-ДД/delete` | POST + CSRF | удалить журнал дня → flash, редирект на список |
| `/admin/logs/delete-all` | POST + CSRF | удалить все журналы |

В URL — дата, а не имя файла: адрес на `.log` Apache мог бы закрыть
правилом `FilesMatch` из корневого `.htaccess`.

## Просмотр дня

- **Важность** определяется по типу записи:
  `Fatal Error`, `Exception` → ошибки; `PHP Warning/Notice` → предупреждения PHP;
  любой другой тип (`Mail`, `Image`, `Files`, `backup`, `backup-restore`…) —
  сообщения модулей. Подписи типов — `ERROR_LOG_TYPE_LABELS`; новый тип
  без подписи показывается как есть.
- **«Одинаковые вместе»** (по умолчанию): записи с тем же типом, сообщением,
  файлом и строкой — одна группа со счётчиком, временем первого и последнего
  случая и до пяти разных адресов. Порядок: ошибки → предупреждения →
  сообщения модулей, внутри — частые сверху. Трассировка — последнего случая.
- **«Каждая по времени»**: все записи, свежие сверху.
- **Поиск** — подстрока в сообщении, `файл:строка` или адресе запроса.
- Пути показываются без корня проекта (`errorLogShortPath()`).
- Файл больше `ERROR_LOG_VIEW_MAX_BYTES` разбирается с конца: на странице
  последние записи и предупреждение, число записей в шапке — по всему файлу,
  полный файл — кнопкой «Скачать файл».

## Публичный API (`app/services/error-logs.php`)

| Функция | Что возвращает |
|---|---|
| `listErrorLogs()` | дни, новые сверху: `name`, `date`, `path`, `bytes`, `counts[error/warning/module]`, `total` |
| `findErrorLog($date)` | файл дня или `null`; ищется в `scandir()`, путь из ввода не собирается |
| `readErrorLogEntries($path)` | `['entries' => [...], 'truncated' => bool]` |
| `parseErrorLogText($text)` | записи: `time`, `type`, `type_label`, `severity`, `message`, `file`, `file_short`, `line`, `method`, `uri`, `trace` |
| `filterErrorLogEntries($entries, $severity, $search)` | отобранные записи |
| `groupErrorLogEntries($entries)` | группы: `entry`, `count`, `first`, `last`, `uris` |
| `countErrorLogEntries($path)` | счётчики по важности, файл читается построчно |
| `deleteErrorLog($date)`, `deleteAllErrorLogs()` | результат удаления |
| `formatErrorLogDate()`, `formatErrorLogWeekday()` | «24 ноября 2026», «вторник» |

## Безопасность

- Раздел за `requireAdmin()` (под-роутер админки), удаление — POST + CSRF
  и подтверждение `data-confirm`.
- Дата из URL — белый шаблон `^\d{4}-\d{2}-\d{2}$`, затем поиск среди
  реальных файлов `errors-ГГГГ-ММ-ДД.log`.
- Весь текст записей выводится через `e()`: в сообщении может оказаться
  ввод посетителя (адрес запроса, текст исключения).
- `storage/logs/` закрыт корневым `.htaccess` и собственным `.htaccess`.
- В журнале бывают адреса почты и аргументы вызовов из трассировки —
  скачанный файл не пересылать посторонним.

## Ограничения

- Читаются только `errors-*.log`. `storage/logs/deploy.log` (журнал
  выкладок, `.docs/app/git-deploy.md`) в раздел не попадает.
- Автоматической очистки нет: старые дни удаляются вручную.
- Время — по часам сервера, как записал логгер.

## Как добавить новый тип записи

`app_write_error_log('МойТип', …)` в коде модуля — запись появится
в разделе сама, в группе «Сообщения модулей». Чтобы показать русскую
подпись — строка в `ERROR_LOG_TYPE_LABELS`; чтобы считать её ошибкой
или предупреждением — строка в `ERROR_LOG_SEVERITY_BY_TYPE`.
