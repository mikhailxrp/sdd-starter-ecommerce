# Модуль: загрузка и обработка изображений

## Назначение

Общий сервис для всех разделов, которым нужны картинки: обложки записей
блога сейчас, фото товаров, аватары и т. п. — потом. Модуль принимает
загруженный файл и по пресету из конфига:

- проверяет его (вес, формат по содержимому, размер в пикселях);
- разворачивает фото с телефона по EXIF;
- режет по центру под пропорцию каждой версии без полей
  (аналог `background-size: cover`), при нехватке пикселей — растягивает;
- сохраняет каждую версию в 1x и 2x (retina) в WebP со сжатием;
- записывает загрузку в таблицу `files` — её показывает файловый менеджер
  `/admin/files` (`.docs/modules/file-manager.md`).

Исходник после нарезки не хранится. Пересохранение через GD стирает EXIF,
включая геометку.

## Где подключён

| Место | Что делает |
|---|---|
| `app/controllers/admin/blog/create.php` | загрузка обложки при создании записи |
| `app/controllers/admin/blog/edit.php` | замена обложки, галочка «Удалить обложку» |
| `app/controllers/admin/blog/delete.php` | удаление обложки вместе с записью |
| `app/controllers/home.php` | версия `card` для списка записей |
| `app/controllers/blog/view.php` | версия `full` для страницы записи |
| `templates/admin/pages/blog/form.tpl` | поле обложки (блок `image-field`) |
| `templates/components/responsive-image.tpl` | вывод `<img srcset>` на публичных страницах |

## Файлы

| Файл | Роль |
|---|---|
| `config/images.php` | все настройки: форматы, лимиты, сжатие, пресеты |
| `app/validators/ImageValidator.php` | `validateImageUpload()`, `isImageUploadEmpty()` |
| `app/services/images.php` | нарезка, сохранение, удаление, данные для разметки |
| `app/models/files.php` | SQL таблицы `files` |
| `templates/components/responsive-image.tpl` | компонент картинки |
| `assets/css/blocks/image-field.css` | поле загрузки в админке |
| `uploads/.htaccess` | запрет выполнения и отдачи скриптов из загрузок |

## Настройки — `config/images.php`

| Константа | Значение | Смысл |
|---|---|---|
| `IMAGE_ALLOWED_TYPES` | `image/jpeg`, `image/png`, `image/webp` | форматы, принимаемые на загрузке (по содержимому) |
| `IMAGE_ALLOWED_EXTENSIONS` | `jpg`, `jpeg`, `png`, `webp` | допустимые расширения исходного имени |
| `IMAGE_MAX_UPLOAD_BYTES` | 10 МБ | предел веса; должен быть меньше `upload_max_filesize` (20M в `.htaccess` и `.user.ini`) |
| `IMAGE_MAX_SOURCE_PIXELS` | 25 Мп | защита от нехватки памяти: GD держит 4 байта на пиксель |
| `IMAGE_DEFAULT_WEBP_QUALITY` | 80 | качество WebP, 0–100 |
| `IMAGE_DENSITIES` | `[1, 2]` | плотности каждой версии |
| `IMAGE_UPLOAD_DIR` | `uploads/` | корень загрузок относительно `ROOT` |
| `IMAGE_PRESETS` | см. ниже | виды изображений проекта |

Все версии сохраняются в WebP, какой бы формат ни загрузили; прозрачность
PNG и WebP сохраняется. Запасного JPEG нет: WebP понимают все поддерживаемые
браузеры (Safari — с 14-й версии), поэтому разметка — обычный `<img srcset>`,
без `<picture>`. На одном и том же исходнике WebP при качестве 80 примерно
на 45% легче JPEG при качестве 80.

### Пресет

```php
'post_cover' => [
    'module'       => 'blog',     // папка в uploads/ и files.module
    'min_width'    => 400,        // меньше — отказ; обычно = самая мелкая версия в 1x
    'min_height'   => 300,
    'webp_quality' => 80,         // необязательно, иначе IMAGE_DEFAULT_WEBP_QUALITY
    'variants'     => [
        'card' => ['width' => 400, 'height' => 300],  // размер в CSS-пикселях
        'full' => ['width' => 720, 'height' => 360],
    ],
],
```

Для `post_cover` получается 4 файла: `card` 400×300 и 800×600,
`full` 720×360 и 1440×720.

**Новый вид изображений** (например, фото товара) — это новый пресет
в `IMAGE_PRESETS`, код сервиса не меняется.

## Хранение

```
uploads/{module}/{ГГГГ}/{ММ}/{16 hex}-{версия}@{плотность}x.webp
uploads/blog/2026/09/aac5cded34d3bdfe-card@2x.webp
```

Имя случайное (`random_bytes`), исходное имя файла хранится только в БД.
Пути в БД — относительно `ROOT`, ссылка собирается через `HOST`.

Таблица `files` — см. `.docs/app/database-schema.md`. Поле `variants`:

```json
{
  "card": {"width": 400, "height": 300,
           "files": {"1": "uploads/blog/2026/09/…-card@1x.webp", "2": "uploads/blog/2026/09/…-card@2x.webp"}},
  "full": {"width": 720, "height": 360, "files": {"1": "…", "2": "…"}}
}
```

Сущность ссылается на файл своим полем: `posts.cover_file_id → files.id`.

**Правило:** новая колонка-ссылка на `files` (фото товара, аватар) — это
новая строка в реестре `FILE_REFERENCES` в `config/files.php`. Без неё
файловый менеджер не увидит, что файл используется, покажет его
как свободный и даст удалить — в том числе массовым удалением.
Чеклист нового модуля с файлами — `.docs/product/logic/file-manager.md`.

## Публичный API

```php
// Валидатор. Пустое поле — не ошибка: необязательность решает контроллер.
isImageUploadEmpty(array $uploadedFile): bool
validateImageUpload(array $uploadedFile, string $presetName): array   // ['file' => 'сообщение'] | []

// Сервис
storeUploadedImage(array $uploadedFile, string $presetName, int $uploadedBy): int  // ID в files, 0 — сбой GD/диска
deleteStoredImage(int $fileId): void                                      // файлы с диска + строка в files
getImageVariant(?string $variantsJson, string $variantName): ?array       // ['src','srcset','width','height'] | null
```

Функции для файлового менеджера (версии на диске, скан `uploads/`,
сверка с `files`) — в том же сервисе, описаны в `.docs/modules/file-manager.md`.

Порядок в контроллере:

1. `validateImageUpload()` вместе с остальными полями формы.
2. `storeUploadedImage()` — только если ошибок нет, иначе на диске
   останутся файлы без записи.
3. Сохранить сущность, записать ей ID файла.
4. При замене — `deleteStoredImage()` старого файла **после** сохранения.

Браузер не возвращает выбранный файл в форму после неудачной отправки,
поэтому при ошибках в других полях форма просит выбрать файл ещё раз.

## Разметка

```php
<?php
$image         = $post['cover'];        // из getImageVariant()
$imageAlt      = $post['title'];
$imageClass    = 'post-list__cover';
$imageSizes    = '(min-width: 700px) 360px, 100vw';
$imagePriority = false;                 // true — картинка в первом экране
include ROOT . 'templates/components/responsive-image.tpl';
?>
```

Результат:

```html
<img class="post-list__cover"
     src=".../…-card@1x.webp"
     srcset=".../…-card@1x.webp 400w, .../…-card@2x.webp 800w"
     sizes="(min-width: 700px) 360px, 100vw"
     width="400" height="300" alt="Заголовок записи" loading="lazy" decoding="async">
```

В `srcset` стоит ширина файла (`400w`, `800w`), а не `1x/2x`: браузер сам
считает, какой файл нужен при данной ширине вёрстки и плотности экрана.
Поэтому на мобильном, где карточка растянута на всю ширину, retina-экран
тоже получает `@2x`. `sizes` описывает ширину картинки в вёрстке —
при правке CSS блока поправить и его.

Картинка первого экрана (`$imagePriority = true`) грузится без `lazy`
и с `fetchpriority="high"`.

## Ограничения и безопасность

- Тип определяется по содержимому (`finfo` + `getimagesize`), расширение
  проверяется отдельно; несовпадение — отказ.
- Удаление файлов идёт только внутри `IMAGE_UPLOAD_DIR`, пути с `..` пропускаются.
- `uploads/.htaccess` запрещает отдавать и выполнять скрипты; корневой
  `.htaccess` и так закрывает все `.php`, кроме точек входа.
- Запрос больше `post_max_size` PHP отдаёт с пустыми `$_POST`/`$_FILES`;
  `isPostTooLarge()` ловит это до проверки CSRF и показывает понятную ошибку.
- Растягивание маленького исходника даёт мягкую картинку — это
  ожидаемо; минимальный размер пресета защищает от совсем мелких.
- Расширения PHP: `gd` с JPEG, PNG и WebP и `fileinfo` — обязательные
  (`composer.json`, проверяют `server-check.php` и `/admin/system`); `exif` — рекомендуемое
  (`suggest` в `composer.json`):
  без него сервис работает, но фото с телефона может лечь боком.
- Анимированный WebP GD не читает — такой файл получит ошибку «Не удалось
  обработать изображение».
- Картинки, загруженные до перехода на WebP, остаются в JPEG/PNG: пути
  хранятся в `files.variants` целиком, разметка работает с любым расширением.
  Пересобрать их в WebP не из чего — исходники не хранятся.
