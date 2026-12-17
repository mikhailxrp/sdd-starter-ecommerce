# Модуль: файловый менеджер (медиатека)

## Назначение

Раздел админки `/admin/files`, где видны **все** загруженные файлы проекта
из таблицы `files`: превью, исходное имя, модуль и пресет, дата и автор
загрузки, вес версий на диске, где файл используется. Здесь же
удаляют ненужные файлы и проверяют, что БД и папка загрузок совпадают.

Менеджер общий для всех модулей. Новый модуль с картинками подключается
к нему одной строкой в `config/files.php` — код менеджера не меняется.

Сценарии с точки зрения продукта (загрузка, замена, удаление, работа
в менеджере) и чеклист подключения нового модуля —
`.docs/product/logic/file-manager.md`.

Что менеджер **не** делает (решения от 2026-09-18):

- не загружает файлы: файл появляется только из формы сущности, поэтому
  у каждого есть пресет и понятное назначение;
- не пересобирает версии под новые размеры — исходники не хранятся
  (`.docs/modules/images.md`);
- не даёт выбрать существующий файл в форме сущности — это отдельная задача;
- не ведёт журнал действий.

При удалении записи блога её обложка удаляется вместе с ней, как и раньше.
Когда появится выбор существующего файла, это правило надо сменить
на «удалять, только если файл больше нигде не используется».

## Где используется файл — реестр ссылок

```php
// config/files.php
define('FILE_REFERENCES', [
    [
        'table'  => 'posts',                 // таблица сущности
        'column' => 'cover_file_id',         // колонка с files.id
        'label'  => 'Обложка записи',        // как показать место в менеджере
        'title'  => 'title',                 // колонка с названием сущности
        'edit'   => 'admin/blog/{id}/edit',  // ссылка на правку от HOST
    ],
]);
```

Отдельной таблицы связей нет: источник правды — колонки самих сущностей,
рассинхронизироваться нечему.

**Правило:** новая колонка-ссылка на `files` = новая строка в реестре.
Без неё менеджер сочтёт файл неиспользуемым и даст его удалить.

Имена таблиц и колонок из реестра подставляются в SQL как идентификаторы.
Перед этим `getFileReferences()` сверяет каждую строку со схемой:
таблица есть в `sqlite_master`, имя — `[A-Za-z_][A-Za-z0-9_]*`, в
`PRAGMA table_info` есть `id`, колонка ссылки и колонка названия.
Строка, не прошедшая сверку, пропускается и пишется в лог
(`storage/logs/`, тип `Files`) — опечатка в конфиге не роняет раздел.

## Маршруты

Все — внутри `/admin`, защищены `requireAdmin()` в `app/controllers/admin/index.php`.
Под-роутер — `app/controllers/admin/files/index.php`.

| URL | Метод | Контроллер | Что делает |
|---|---|---|---|
| `/admin/files` | GET | `list.php` | список, фильтры, пагинация, сводка |
| `/admin/files/delete-unused` | POST | `delete-unused.php` | удалить все неиспользуемые |
| `/admin/files/check` | GET | `check.php` | отчёт проверки целостности |
| `/admin/files/check/download-orphans` | GET | `download-orphans.php` | скачать все файлы-сироты ZIP-архивом |
| `/admin/files/check/delete-orphan` | POST | `delete-orphan.php` | удалить файл-сироту с диска |
| `/admin/files/check/delete-all-orphans` | POST | `delete-all-orphans.php` | удалить все файлы-сироты с диска |
| `/admin/files/check/clear-reference` | POST | `clear-reference.php` | обнулить битую ссылку сущности |
| `/admin/files/{id}` | GET | `view.php` | карточка файла |
| `/admin/files/{id}/delete` | POST | `delete.php` | удалить файл (`back=check` — вернуться в отчёт) |

Все POST — с CSRF и подтверждением (`data-confirm`, `confirm-submit.js`),
заканчиваются `redirectTo()` с flash-сообщением.

Выгрузка архива — единственное действие на GET: она ничего не меняет,
а PRG к отдаче файла неприменим — после POST редиректить некуда. Раздел
и так закрыт `requireAdmin()`, а сами файлы лежат в публичной папке
загрузок и доступны по прямой ссылке.

## Список

- Фильтры — обычная GET-форма без JS: `module` (из `getFileModules()`),
  `usage` = `used` | `unused`, `q` — подстрока исходного имени (до 100 знаков).
  Значение не из списка молча игнорируется.
- Поиск идёт через `LIKE … ESCAPE '\'`, `%` и `_` в запросе экранируются.
  SQLite без регистра сравнивает только латиницу — кириллица ищется
  с учётом регистра.
- Новые сверху (`created_at DESC, id DESC`), 24 на страницу; номер страницы
  за пределами — прижимается к последней.
- Сводка: всего файлов и места (сумма `stored_bytes`), из них неиспользуемые.
- Превью — самая мелкая версия с файлом на диске. Нет версий (не картинка)
  или они пропали с диска — иконка документа с типом из MIME.

## Удаление

- Используемый файл удалить нельзя: кнопка неактивна, рядом — где он
  используется. Сервер проверяет то же самое заново (`getFileUsages()`).
- Удаление — `deleteStoredImage()`: версии с диска и строка в `files`.
- «Удалить неиспользуемые (N)» берёт список заново в момент запроса,
  а не из формы: файл, прикреплённый к записи после открытия страницы,
  не удалится.

## Проверка целостности

Отчёт ничего не меняет сам — каждое расхождение исправляется своей кнопкой.

| Расхождение | Как ищется | Кнопка |
|---|---|---|
| Запись в `files` без файлов на диске | `findFileRecordsWithMissingFiles()`: хотя бы одной версии из `variants` нет | «Удалить запись» (если файл не используется) |
| Файл в `uploads/` без записи | `findOrphanUploads()`: скан диска минус все пути из `variants` | «Скачать все архивом», «Удалить все с диска», «Удалить с диска» у каждого |
| Ссылка сущности на несуществующий `files.id` | `getBrokenFileReferences()` | «Убрать ссылку» — колонка = NULL |

Внешний ключ `ON DELETE SET NULL` не даёт появиться битой ссылке через
приложение; третья проверка ловит правку БД вручную.

Защита действий: путь сироты сверяется со свежим списком сирот, битая
ссылка обнуляется, только если она всё ещё битая и указывает на тот же
`file_id`. Подделанный путь (`../`, чужой используемый файл) не удаляется.

Массовые действия список из формы не принимают — берут его заново
в момент запроса. Файл, который успели учесть в `files`, пока страница
была открыта, ни в архив, ни под удаление не попадёт.

Архив собирается в `storage/temp/`, отдаётся и тут же удаляется. Пути
внутри архива относительные, от корня проекта: распаковка поверх проекта
вернёт файлы ровно туда, откуда они взяты.

## Публичный API

```php
// app/models/files.php
getFilesPage(array $filters, int $limit, int $offset): array   // + uploader_email
countFiles(array $filters): int
getFilesSummary(): array          // total_count, total_bytes, unused_count, unused_bytes
getFileModules(): array
getFileUploaderEmail(int $userId): string
getAllFileRecords(): array
getFileReferences(): array        // проверенные строки реестра, ключ — индекс в FILE_REFERENCES
getFileUsages(int $fileId): array // [['label', 'title', 'url'], ...]
countFileUsages(array $fileIds): array   // [fileId => count], один запрос UNION ALL
getUnusedFileIds(): array
getBrokenFileReferences(): array
clearFileReference(int $referenceIndex, int $entityId, int $fileId): void

// app/services/images.php
getStoredFileVariants(string $variantsJson): array  // версия, плотность, размер, путь, url, bytes|null
getFilePreviewImage(string $variantsJson): ?array    // как getImageVariant(), самая мелкая версия
isUploadPathSafe(string $relativePath): bool
scanUploadedFiles(): array        // только внутри IMAGE_UPLOAD_DIR, без .gitkeep/.htaccess и симлинков
findFileRecordsWithMissingFiles(): array
findOrphanUploads(): array        // path, url, bytes
deleteOrphanUpload(string $relativePath): bool
deleteAllOrphanUploads(): int     // удаляет всех сирот разом, возвращает число
createOrphanUploadsArchive(): ?string  // ZIP всех сирот в storage/temp, null — сирот нет

// app/core/helpers.php
formatFileSize(int $bytes): string          // «512 Б», «115 КБ», «1,2 МБ»
formatUtcDateTime(string $utc, string $format = 'd.m.Y H:i'): string  // UTC из БД → местное время
```

## Файлы

| Файл | Роль |
|---|---|
| `config/files.php` | реестр `FILE_REFERENCES` |
| `app/controllers/admin/files/*.php` | под-роутер и действия |
| `templates/admin/pages/files/{list,view,check}.tpl` | страницы |
| `templates/admin/components/file-thumb.tpl` | превью или иконка по типу |
| `templates/admin/components/pagination.tpl` | пагинация с сохранением GET-фильтров |
| `assets/css/blocks/file-*.css`, `pagination.css`, `meta-list.css`, `usage-list.css`, `check-group.css`, `back-link.css` | вёрстка |
| `assets/js/modules/copy-link.js` | кнопка «Копировать ссылку» (`data-copy-link`) |

## Ограничения

- Не-картинки менеджер показывает (иконка по типу), но сервис загрузки
  пока принимает только изображения.
- Проверка целостности сканирует весь `uploads/` за один запрос — на
  десятках тысяч файлов её стоит перевести в фоновую задачу.
- Архив «Скачать все» собирается через `ZipArchive` — нужно расширение
  `zip` (рекомендуемое, `suggest` в `composer.json`; видно в `/admin/system`).
- Clipboard API работает на HTTPS и localhost; на HTTP ссылка копируется
  запасным способом через `execCommand`.
