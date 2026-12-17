# Controllers

Контроллеры — обычные PHP-файлы, не классы. Подключаются через `require` из роутера.

---

## Принципы

- Один файл = одно действие (кроме роутер-контроллеров)
- Никакого SQL — только вызовы функций моделей
- Всегда заканчивается `renderTemplate()`, `redirectTo()` или `exit`
- POST-действия всегда заканчиваются `redirectTo()` (PRG-паттерн)
- `requireUser()` / `requireAuth()` — в самом начале, до загрузки данных

---

## Типы контроллеров

### GET-страница
1. `require` моделей
2. `requireNumericId()` для ID из `$segments`
3. Загрузить данные, `requireFound()` если нужна запись
4. `renderTemplate()`

### POST-действие
1. `if (!isPost()) redirectTo(...)` — отклонить не-POST
2. Извлечь и провалидировать `$_POST`
3. Вызвать модель
4. `redirectTo()` — всегда, никогда не рендерить после POST

### Форма (GET + POST)
```php
$errors = [];
$old    = ['name' => $entity['name']];  // на GET — данные из БД

if (isPost()) {
    $old    = ['name' => trim($_POST['name'] ?? '')];
    $errors = validateEntityData($_POST);

    if (empty($errors)) {
        updateEntity($id, $old);
        redirectTo('admin/entities');
    }
}

renderTemplate('pages/entity-edit.tpl', ['entity' => $entity, 'old' => $old, 'errors' => $errors]);
// renderTemplate — вне isPost(), рендерит и на GET, и при ошибках
```

### Форма с изображением
Картинки — только через общий сервис `app/services/images.php`
(`.docs/modules/images.md`). Эталон — `app/controllers/admin/blog/create.php`
и `edit.php`. У формы — `enctype="multipart/form-data"`.

```php
require_once ROOT . 'app/validators/ImageValidator.php';
require_once ROOT . 'app/services/images.php';

// До CSRF: запрос больше post_max_size приходит с пустыми $_POST и $_FILES.
if (isPostTooLarge()) {
    $errors['cover'] = 'Файл слишком большой: не больше ' . formatFileSize(IMAGE_MAX_UPLOAD_BYTES);
} elseif (isPost()) {
    // ... CSRF, $input, $errors = validateProductData($input);

    $coverUpload = $_FILES['cover'] ?? [];
    $hasCover    = !isImageUploadEmpty($coverUpload);     // поле необязательное

    if ($hasCover) {
        $coverErrors = validateImageUpload($coverUpload, 'product_photo');

        if (!empty($coverErrors)) {
            $errors['cover'] = $coverErrors['file'];
        }
    }

    // Файл обрабатывается, только когда ошибок нет, — иначе на диске
    // останутся версии без записи.
    $coverFileId = 0;

    if (empty($errors) && $hasCover) {
        $coverFileId = storeUploadedImage($coverUpload, 'product_photo', currentUserId());

        if ($coverFileId === 0) {
            $errors['cover'] = 'Не удалось обработать изображение, попробуйте другой файл';
        }
    }

    if (empty($errors)) {
        $productId = createProduct($input);
        setProductCover($productId, $coverFileId ?: null);
        redirectTo('admin/products');
    }
}
```

`require_once`, а не `require`: валидатор сам подключает сервис.
При замене картинки старая удаляется `deleteStoredImage()` **после**
сохранения записи, при удалении сущности — вместе с ней.

Колонку сущности со ссылкой на файл (`products.photo_file_id`) внесите
строкой в `FILE_REFERENCES` (`config/files.php`) — иначе файловый менеджер
покажет файл как неиспользуемый. Сценарий целиком —
`.docs/product/logic/file-manager.md`.

### Роутер-контроллер
Только диспетчеризация. После каждого `require` — обязательный `return`.
Паттерны — см. `.docs/app/router.md`.

### JSON-эндпоинт
```php
header('Content-Type: application/json');
// ... данные через array_map(), URL через HOST, цены через formatPrice()
echo json_encode(['success' => true, 'items' => $result]);
exit;
```

---

## Обработка входных данных

```php
// Строки — всегда trim()
$name = trim($_POST['name'] ?? '');

// Многострочные поля (<textarea>) — postText(): trim плюс переносы к \n.
// Браузер по HTML-спецификации всегда шлёт \r\n, на любой ОС.
$content = postText('content');

// Числа — (int) + проверка > 0
$id = (int)($_POST['product_id'] ?? 0);

// Пагинация
$page = max(1, (int)($_GET['page'] ?? 1));

// Email и критические данные — из БД, никогда из $_POST
$user  = getUserById(getCurrentUserId());
$email = $user['email'];  // не $_POST['email']!
```

---

## Валидация

```php
require ROOT . 'app/validators/ProductValidator.php';
$errors = validateProductData($_POST);  // ['field' => 'Сообщение'] или []
```

Несколько валидаторов: `array_merge(validateA($_POST), validateB($_POST))`.

---

## Flash-сообщения

```php
// После успешного действия:
setFlash('success', 'Товар добавлен');
redirectTo('admin/products');

// В следующем запросе перед renderTemplate:
$flash = getFlash('success');  // прочитать и удалить
```

---

## Многошаговые формы

Ошибки и данные между шагами — через `$_SESSION`:
```php
// Сохранить при ошибке:
$_SESSION['checkout_errors'] = $errors;
$_SESSION['checkout_old']    = $formData;
redirectTo('order/checkout/form');

// Прочитать и очистить в следующем шаге:
$errors  = $_SESSION['checkout_errors'] ?? [];
$oldData = $_SESSION['checkout_old'] ?? [];
unset($_SESSION['checkout_errors'], $_SESSION['checkout_old']);
```

---

## require vs require_once

`require_once` — когда модель может быть подключена из нескольких sub-контроллеров в одном запросе (роутер подключил её до диспетчеризации).

---

## Что запрещено

- SQL напрямую — только через функции моделей
- `e()`, `htmlspecialchars()` — задача шаблона
- HTML/CSS — только в шаблонах
- Рендер после POST без редиректа
- Большая бизнес-логика — выносить в `app/services/`
