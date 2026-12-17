# Архитектурные правила PHP-проекта

MVC без фреймворка, файлы с функциями вместо классов.

Все примеры взяты из референс-модуля, который лежит в шаблоне:
раздел `blog` (`app/controllers/blog/` — публичный просмотр,
`app/controllers/admin/blog/` — управление в админке, `app/models/posts.php`,
`app/validators/PostValidator.php`, `templates/pages/blog/`,
`templates/admin/pages/blog/`). Ниже примеры упрощены до одного уровня URL.
Это эталон — новые разделы делаются по его образцу.

---

## Структура директорий

```
app/
├── core/           # Ядро: router.php, db.php, renderer.php, helpers.php, error-logger.php
├── models/         # Модели — один файл на сущность, только SQL
├── validators/     # Валидаторы — один файл на сущность
├── services/       # Сервисы — загрузка файлов, email, внешние API
├── helpers/        # Утилиты представления и мелкие хелперы
└── controllers/    # Контроллеры — один файл на одно действие
    ├── home.php
    ├── blog/
    │   ├── index.php     # Под-роутер раздела /blog
    │   ├── list.php
    │   ├── view.php
    │   ├── create.php
    │   ├── edit.php
    │   └── delete.php
    └── admin/            # Контроллеры админки
        └── blog/
            ├── index.php
            ├── list.php
            ├── create.php
            ├── edit.php
            └── delete.php

templates/
├── partials/       # head, header, footer публичной части
├── components/     # переиспользуемые блоки публичной части
├── pages/          # страницы публичной части
└── admin/          # ВСЕ шаблоны админки — только здесь
    ├── partials/   # head, header, sidebar админки
    ├── components/ # переиспользуемые блоки админки
    └── pages/      # страницы админки
```

Под-роутер раздела называется `index.php` либо `_router.php` — обе формы
допустимы. `_router.php` используется там, где у раздела нет собственного
«списка» по корневому URL.

### Шаблоны админки — всегда в `templates/admin/`

Правило без исключений: всё, что относится к админке, лежит внутри
`templates/admin/` с той же разбивкой `partials/ components/ pages/`.
Публичные и админские шаблоны не смешиваются ни в одну сторону.

```
# Правильно
templates/admin/pages/blog/list.tpl
templates/admin/pages/blog/form.tpl
templates/admin/components/data-table.tpl
templates/admin/partials/sidebar.tpl

# Неправильно
templates/pages/admin/blog/list.tpl       ← админка вне templates/admin/
templates/pages/admin-blog.tpl            ← админка среди публичных страниц
templates/components/admin-table.tpl      ← админский блок среди публичных
```

Вызов из контроллера админки:

```php
renderTemplate('admin/pages/blog/list.tpl', ['posts' => getAllPosts()]);
```

`layouts/` не используем — компоновка собирается из partials.

---

## Правило 1: один контроллер — одно действие — один файл

Каждое действие (список, просмотр, создание, редактирование, удаление) живёт
в **отдельном файле**.

```
# Правильно
app/controllers/blog/create.php   ← только создание
app/controllers/blog/edit.php     ← только редактирование
app/controllers/blog/delete.php   ← только удаление
app/controllers/blog/index.php    ← только диспетчеризация

# Неправильно
app/controllers/blog.php          ← все действия в одном файле
```

Если файл контроллера превышает ~80 строк основной логики — сигнал, что он
делает слишком много.

---

## Правило 2: роутинг — плоская карта плюс цепочка диспетчеров

**Карта маршрутов** — `config/routes.php`. Ключ — начало URL, значение — файл:

```php
$routes = [
    '/'        => ROOT . 'app/controllers/home.php',
    'blog'     => ROOT . 'app/controllers/blog/index.php',
];
```

**Главный роутер** (`app/core/router.php`) парсит URL в массив `$segments`:

```php
// URL: /blog/42/edit
// $segments = ['blog', '42', 'edit']
```

**Под-роутер раздела** — `app/controllers/blog/index.php` — читает
`$segments[1]`/`$segments[2]` и подключает файл действия. Числовой сегмент
проходит через `requireNumericId()` и остаётся доступен файлу действия
как `$postId`:

```php
$subAction = $segments[1] ?? '';

if ($subAction === '') {
    require ROOT . 'app/controllers/blog/list.php';
    return;
}

if ($subAction === 'create') {
    require ROOT . 'app/controllers/blog/create.php';
    return;
}

if (is_numeric($subAction)) {
    $postId = requireNumericId($subAction);
    $action    = $segments[2] ?? '';

    if ($action === 'edit') {
        require ROOT . 'app/controllers/blog/edit.php';
        return;
    }

    if ($action === 'delete') {
        require ROOT . 'app/controllers/blog/delete.php';
        return;
    }

    abort404();
}
```

Если у действия разное поведение на GET и POST, диспетчер разводит их по разным
файлам — форма и её обработчик остаются отдельными контроллерами.

### Правило именования URL

| Действие       | URL                       | Метод |
|----------------|---------------------------|-------|
| Список         | `/blog`                   | GET   |
| Просмотр       | `/blog/{slug}`            | GET   |
| Форма создания | `/blog/create`            | GET   |
| Сохранить      | `/blog/create`            | POST  |
| Форма правки   | `/blog/42/edit`           | GET   |
| Обновить       | `/blog/42/edit`           | POST  |
| Удалить        | `/blog/42/delete`         | POST  |

Удаление и изменение данных — **только POST**, проверка через `isPost()`.

---

## Правило 3: валидаторы — в отдельной папке

Логика валидации **не живёт в контроллере**, она выносится в `app/validators/`.

**Именование файла:** `{Сущность}Validator.php`
**Именование функций:** `validate{Что}Data(array $data): array`

Валидатор **всегда возвращает массив ошибок** (пустой — если всё ок):

```php
// app/validators/PostValidator.php

function validatePostData(array $data): array
{
    $errors = [];

    $title = trim((string)($data['title'] ?? ''));

    if ($title === '') {
        $errors['title'] = 'Введите заголовок';
    } elseif (mb_strlen($title) > 200) {
        $errors['title'] = 'Заголовок не длиннее 200 символов';
    }

    $status = (string)($data['status'] ?? 'draft');

    if (!in_array($status, ['draft', 'published'], true)) {
        $errors['status'] = 'Выберите корректный статус';
    }

    return $errors;
}
```

В контроллере валидатор подключается через `require` и вызывается напрямую.

---

## Правило 4: модели — только запросы к БД

Файл модели содержит **только функции, работающие со своей таблицей**. Никакой
валидации, никаких редиректов, никаких вызовов сервисов.

**Именование файла:** имя сущности в нижнем регистре — `posts.php`,
`comments.php`, `orders.php`. Модели админских разделов — с префиксом:
`admin_users.php`.

**Именование функций:** глагол + сущность.

```php
// app/models/posts.php

function getAllPosts(): array { ... }
function getPublishedPosts(int $limit, int $offset): array { ... }
function getPostById(int $id): array|false { ... }
function createPost(array $data): int { ... }   // возвращает ID новой записи
function updatePost(int $id, array $data): void { ... }
function deletePost(int $id): void { ... }
```

Все запросы — только через PDO с именованными параметрами, никаких интерполяций:

```php
// Правильно
$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = :id');
$stmt->execute([':id' => $id]);

// Неправильно — SQL-инъекция
$pdo->query("SELECT * FROM posts WHERE id = $id");
```

`LIMIT`/`OFFSET` — всегда через `bindValue(..., PDO::PARAM_INT)`:

```php
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
```

---

## Правило 5: сервисы — переиспользуемая инфраструктурная логика

Сервисы — код, который не относится ни к БД, ни к валидации, но переиспользуется
в нескольких контроллерах. Именование файлов — kebab-case.

```
app/services/
├── images.php           # загрузка изображений: нарезка 1x/2x, WebP, учёт в files
├── mail.php             # отправка писем
└── otp-auth.php         # генерация и проверка одноразовых кодов
```

Изображения — один общий сервис на весь проект. Новый вид картинок
(аватар, фото товара) — это новый пресет в `config/images.php`,
а не новый сервис `avatar-upload.php`. Подробно — `.docs/modules/images.md`.

Каждая загрузка учитывается в таблице `files` и видна в файловом менеджере
`/admin/files`. Колонка сущности со ссылкой на `files.id` записывается
в реестр `FILE_REFERENCES` (`config/files.php`) — по нему менеджер знает,
где используется файл. Сценарий — `.docs/product/logic/file-manager.md`.

Отдельно `app/helpers/` — утилиты представления и мелкие функции, не тянущие на
сервис: подготовка данных для шаблона, форматирование, разбор markdown.

---

## Правило 6: паттерн POST → Redirect → GET

После любого успешного изменения данных — **всегда редирект**. Это предотвращает
повторную отправку формы при обновлении страницы.

```php
if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input = [
        'title'  => trim($_POST['title'] ?? ''),
        'status' => trim($_POST['status'] ?? 'draft'),
    ];

    $errors = validatePostData($input);

    if (empty($errors)) {
        createPost($input);
        setFlash('success', 'Запись создана');
        redirectTo('blog');   // ← обязательно после успеха
    }
}

// Если ошибки есть — рендерим форму снова с $errors и $input
renderTemplate('pages/blog/form.tpl', ['errors' => $errors, 'input' => $input]);
```

Строки из `$_POST` — всегда через `trim()`, числа — через `(int)`.
Многострочные поля (`<textarea>`) — через `postText()`: тот же `trim()`
плюс приведение переносов к `\n`, потому что браузер отправляет их в `\r\n`
независимо от ОС.
Email и другие критические данные берутся из БД, а не из `$_POST`.

---

## Правило 7: глобальные хелперы и защита роутов

`app/core/helpers.php`:

```php
e(string $value): string            // экранирование HTML — для ЛЮБЫХ данных в шаблоне
asset(string $path): string         // URL ассета с cache-busting ?v=<mtime>
redirectTo(string $path): never     // редирект с завершением скрипта
isPost(): bool
isGet(): bool
jsonResponse(array $data, int $code): never
setFlash(string $key, string $message): void
getFlash(string $key): ?string
formatPrice(int $price): string
pluralRu(int $n, string $one, string $few, string $many): string
abort404(): never
requireFound(mixed $value): void    // 404, если запись не найдена
requireNumericId(mixed $value): int // 404, если ID в URL не число
csrfToken() / csrfField() / verifyCsrfToken()
```

CSRF: в форме — `csrfField()`, в обработчике — `verifyCsrfToken($_POST['_csrf'] ?? '')`.

Функции сессии и защиты роутов живут в `app/core/auth.php` и вызываются
**первой строкой контроллера или под-роутера** (в шаблоне так защищена
вся админка — `app/controllers/admin/index.php`):

```php
requireAuth(): void          // любой вошедший, гостя ведёт на /login
requireAdmin(): void         // только админ
isLoggedIn(): bool / isAdmin(): bool
loginUser(array $user): void / logoutUser(): void
currentUserId(): int / currentUserEmail(): string
```

Проверка пароля и блокировка перебора — в сервисах, не в ядре.
Сценарий целиком — `.docs/product/logic/admin-auth.md`.

---

## Правило 8: подключение файлов через ROOT-константу

```php
// Правильно
require ROOT . 'app/models/posts.php';
require ROOT . 'app/validators/PostValidator.php';

// Неправильно
require __DIR__ . '/../../models/posts.php';
require 'app/models/posts.php';
```

`require_once` — для файлов, которые может подключить и другой участник цепочки
(общие хелперы, модели, используемые несколькими контроллерами). Иначе получите
фатал «Cannot redeclare».

---

## Правило 9: шаблоны — через renderTemplate()

Контроллер не выводит HTML напрямую, он передаёт данные в шаблон:

```php
renderTemplate('pages/blog/list.tpl', [
    'posts' => getAllPosts(),
    'success'  => getFlash('success'),
]);
```

В шаблоне строки экранируются через `e()`, числа приводятся через `(int)`,
цены — через `formatPrice()`, ссылки — через `HOST`, пути `include` — через `ROOT`:

```php
<h1><?= e($post['title']) ?></h1>
<span><?= (int)$post['id'] ?></span>
<a href="<?= HOST ?>blog/<?= e($post['slug']) ?>">Открыть</a>
<?php include ROOT . 'templates/partials/header.tpl'; ?>
```

---

## Типичный контроллер создания ресурса

```php
<?php
// app/controllers/blog/create.php

require ROOT . 'app/models/posts.php';
require ROOT . 'app/validators/PostValidator.php';

$errors = [];
$input  = ['title' => '', 'slug' => '', 'status' => 'draft'];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input = [
        'title'  => trim($_POST['title'] ?? ''),
        'slug'   => trim($_POST['slug'] ?? ''),
        'status' => trim($_POST['status'] ?? 'draft'),
    ];

    $errors = validatePostData($input);

    if (empty($errors)) {
        $slugBase = $input['slug'] !== '' ? $input['slug'] : generatePostSlug($input['title']);

        createPost([
            'title'  => $input['title'],
            'slug'   => makeUniquePostSlug($slugBase),
            'status' => $input['status'],
        ]);

        setFlash('success', 'Запись создана');
        redirectTo('blog');
    }
}

renderTemplate('pages/blog/form.tpl', [
    'post'    => null,
    'input'   => $input,
    'errors'  => $errors,
]);
```

## Типичный контроллер редактирования ресурса

```php
<?php
// app/controllers/blog/edit.php
// $postId задан в под-роутере через requireNumericId()

require ROOT . 'app/models/posts.php';
require ROOT . 'app/validators/PostValidator.php';

$post = getPostById($postId);
requireFound($post);

$errors = [];
$input  = [
    'title'  => (string)$post['title'],
    'slug'   => (string)$post['slug'],
    'status' => (string)$post['status'],
];

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input = [
        'title'  => trim($_POST['title'] ?? ''),
        'slug'   => trim($_POST['slug'] ?? ''),
        'status' => trim($_POST['status'] ?? 'draft'),
    ];

    $errors = validatePostData($input);

    if (empty($errors)) {
        updatePost($postId, $input);
        setFlash('success', 'Запись сохранена');
        redirectTo('blog');
    }
}

renderTemplate('pages/blog/form.tpl', [
    'post'    => $post,
    'input'   => $input,
    'errors'  => $errors,
]);
```

## Типичный контроллер удаления ресурса

```php
<?php
// app/controllers/blog/delete.php

require ROOT . 'app/models/posts.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$post = getPostById($postId);
requireFound($post);

deletePost($postId);

setFlash('success', 'Запись удалена');
redirectTo('blog');
```

---

## Чеклист при создании нового раздела

- [ ] Добавить таблицу в `config/database.php` и описать её в `.docs/app/database-schema.md`
- [ ] Создать модель: `app/models/{сущность}.php` с CRUD-функциями
- [ ] Создать валидатор: `app/validators/{Сущность}Validator.php`
- [ ] Создать папку контроллеров: `app/controllers/{раздел}/`
- [ ] Создать `index.php` (или `_router.php`) — под-роутер раздела
- [ ] Создать отдельные файлы действий: `list.php`, `create.php`, `edit.php`, `delete.php`
- [ ] Добавить маршрут в `config/routes.php`
- [ ] Поставить защиту роута (`requireAuth()` / `requireAdmin()`) в начале под-роутера
- [ ] Создать шаблоны: публичные — в `templates/pages/{раздел}/`,
      админские — в `templates/admin/pages/{раздел}/`
- [ ] Все формы — POST с `csrfField()`, все успешные операции — `redirectTo()`
- [ ] Все данные из БД/POST в шаблонах — через `e()`
- [ ] Все SQL-запросы — параметризованные PDO
- [ ] Картинки — через `storeUploadedImage()`, колонка-ссылка на `files` — строкой в `FILE_REFERENCES`

---

## Антипаттерны — чего не делать

| Антипаттерн | Правило |
|---|---|
| Валидация прямо в контроллере | Выноси в `app/validators/` |
| Один файл для list + create + edit + delete | Один файл — одно действие |
| SQL-запросы внутри контроллера | Только через функции модели |
| Интерполяция переменных в SQL | Только PDO с именованными параметрами |
| Вывод данных без `e()` | Всегда экранируй данные из БД и запроса |
| Удаление/изменение по GET-запросу | Мутирующие операции — только POST |
| POST-форма без CSRF-токена | `csrfField()` + `verifyCsrfToken()` |
| `require` с относительным путём | Всегда через `ROOT . 'путь'` |
| Сервисная логика в модели или контроллере | Сервисы — в `app/services/` |
| Редирект или рендер из модели | Модель возвращает данные, и только |
| Бизнес-логика или SQL в шаблоне | Шаблон только выводит переданные данные |
| Шаблон админки вне `templates/admin/` | Все шаблоны админки — в `templates/admin/{partials,components,pages}/` |
