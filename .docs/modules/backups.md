# Модуль: резервные копии

## Назначение

Копия базы и загруженных файлов одним ZIP-архивом: создание, хранение,
скачивание, загрузка готового архива и восстановление сайта из него.
Сценарий для админа — `.docs/product/logic/backups.md`.

## Где подключён

| Место | Что делает |
|---|---|
| `/admin/backups` | раздел «Копии» в шапке админки |
| `app/controllers/admin/index.php` | маршрут `backups` → под-роутер |
| `index.php` | подключает `config/backups.php` |
| `server-check.php` | проверяет запись в `storage/backups` |

## Файлы

| Файл | Роль |
|---|---|
| `config/backups.php` | папки, формат, допустимые расширения, пределы |
| `app/services/backups.php` | создание, список, проверка архива, импорт, восстановление, удаление |
| `app/core/migrations.php` | применение миграций — общее с `migrate.php` |
| `app/core/db.php` | `closeDB()` — закрыть подключение перед подменой файла базы |
| `app/validators/BackupValidator.php` | `validateBackupUpload()`, `backupUploadLimit()` |
| `app/controllers/admin/backups/*.php` | под-роутер и действия (по файлу на действие) |
| `templates/admin/pages/backups/{list,restore}.tpl` | список и подтверждение восстановления |
| `assets/css/blocks/backup-table.css`, `file-input.css` | таблица копий, поле выбора файла |
| `assets/css/sections/backups.css` | пояснение, форма загрузки, блок восстановления |
| `storage/backups/` | архивы (`.gitkeep` и `.htaccess` с `Require all denied` — в git) |

## Формат архива

```
manifest.json      {"format": "sdd-starter-backup", "version": 1,
                    "created_at": "UTC Y-m-d H:i:s", "created_by": email,
                    "app_name", "migrations": [...], "files_count",
                    "files_bytes", "database_bytes"}
database.sqlite    слепок VACUUM INTO (на SQLite < 3.27 — checkpoint + copy)
uploads/…          файлы uploads/ без скрытых и служебных
```

Картинки кладутся без сжатия (`CM_STORE`) — они уже сжаты.
Имена: `backup-…` (вручную), `before-restore-…` (страховка),
`uploaded-…` (загружена), любое другое безопасное `*.zip` — «Добавлена
на сервер» (положили по FTP/SSH).

## Публичный API

```php
backupUnavailableReason(): string          // '' или почему раздел не работает (нет zip, нет записи)
listBackups(): array                       // [name, kind, kind_label, bytes, created_at, manifest|null], новые сверху
findBackup(string $name): ?array           // + path; имя — только из списка папки
compareBackupSchema(array $manifest): array // ['pending' => [...], 'unknown' => [...]]
createBackup(string $kind, string $createdBy): array      // ['ok', 'name', 'error']
importUploadedBackup(array $uploadedFile): array         // ['ok', 'name', 'error']
restoreBackup(string $name, string $restoredBy): array   // ['ok', 'error', 'safety']
deleteBackup(string $name): bool
getBackupsTotalBytes(array $backups): int
getBackupFreeSpace(): ?int
```

## Настройки (`config/backups.php`)

| Константа | Значение | Смысл |
|---|---|---|
| `BACKUP_DIR` | `storage/backups/` | где лежат архивы |
| `BACKUP_TEMP_DIR` | `storage/temp/` | распаковка при проверке и восстановлении, чистится сразу |
| `BACKUP_LOCK_PATH` | `storage/temp/backup.lock` | `flock`: создание и восстановление не идут параллельно |
| `BACKUP_UPLOAD_EXTENSIONS` | webp, jpg, jpeg, png, gif, avif | что допускается в `uploads/` архива. Новый тип загрузок — добавить сюда |
| `BACKUP_MAX_ENTRIES` | 50 000 | предел записей в архиве |
| `BACKUP_MAX_UNPACKED_BYTES` | 4 ГБ | предел распакованных байт, считается по факту |
| `BACKUP_MAX_UPLOAD_BYTES` | 512 МБ | предел формы; реальный — меньшее из него и `upload_max_filesize`/`post_max_size` |

## Безопасность

- Раздел — `requireAdmin()`; изменения — POST + CSRF; восстановление —
  ещё и пароль текущего админа (украденной сессии недостаточно),
  неверный пароль — задержка 0,5 с.
- Архивы вне веба: `storage/` закрыт корневым `.htaccess` и nginx-конфигом,
  `storage/backups/.htaccess` — вторая линия, если нет `mod_rewrite`.
  Отдача — только `download.php` с `Content-Disposition: attachment`.
- Имя из URL: белый шаблон `^[A-Za-z0-9][A-Za-z0-9._-]{0,150}\.zip$`,
  затем поиск в `scandir()` папки — путь из ввода не собирается.
- Проверка архива (структура, пути, симлинки, скрипты, zip-бомба, база,
  миграции) — таблица в `.docs/product/logic/backups.md`. Выполняется
  при загрузке и повторно при восстановлении: файл, положенный по FTP,
  проходит ту же проверку.
- База из архива открывается с `PRAGMA trusted_schema = OFF`
  и `cell_size_check = ON`.
- Удаление временных папок — только внутри `storage/temp/` и `uploads/`
  (проверка `realpath`), по симлинкам не ходит.

## Как устроено восстановление

1. `prepareRestore()` — распаковка в `storage/temp/backup-restore-…/`,
   проверка базы, `migrateRestoredDatabase()` для старых копий.
2. `createBackupLocked('before-restore')` — без страховки не продолжаем.
3. `swapUploads()` — содержимое `uploads/` (кроме скрытых файлов)
   переезжает в `uploads-old/` временной папки, на его место — файлы копии.
   Сама папка `uploads/` и её `.htaccess` не трогаются.
4. `swapDatabase()` — новый файл копируется в `database/.restore-….sqlite`,
   WAL текущей базы сбрасывается, подключение закрывается (`closeDB()`),
   затем `rename()` поверх `database.sqlite` и удаление `-wal`/`-shm`.
   Ошибка — `rollbackUploads()`.
5. Временная папка удаляется, контроллер делает `logoutUser()`.

`rename()` атомарен в пределах одной файловой системы: `storage/temp/`,
`uploads/` и `database/` должны быть на одном томе (так и есть в обычной
установке и в Docker с одним bind-mount).

## Зависимости

- Расширение `zip` (`suggest` в `composer.json`). Без него раздел
  показывает причину и прячет действия; статус — в `/admin/system`.
- SQLite 3.27+ для `VACUUM INTO`; на более старой — запасной путь.

## Ограничения

См. `.docs/product/logic/backups.md`, раздел «Ограничения».
