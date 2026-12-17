# Router

**Файлы:** `app/core/router.php` — `parseRoute()`, `config/routes.php` — маршруты.

---

## Поток запроса

```
Request → index.php → parseRoute() → $segments
→ config/routes.php: $module = $segments[0]
→ require app/controllers/{module}/index.php
→ Controller → renderTemplate() / redirectTo()
```

---

## $segments — URL-сегменты

`parseRoute()` разбивает путь URL по `/`, без query string.

| URL | `$segments` |
|-----|-------------|
| `/` | `[]` |
| `/catalog` | `['catalog']` |
| `/product/123` | `['product', '123']` |
| `/admin/products/5/edit` | `['admin', 'products', '5', 'edit']` |

---

## config/routes.php

Маппит первый сегмент на файл контроллера. Нет бизнес-логики.
Ненайденный маршрут → HTTP 404 + `not-found.php`.

---

## Публичные адреса профилей

Публичный профиль доступен только по username: `/user/{username}`
(`app/controllers/user/view.php`). Числовых адресов вида `/profile/{id}`
в публичной части нет намеренно — иначе пользователей можно перебрать по id.
Внутренние адреса по id остаются только в админке (`/admin/students/{id}`).

Приватный профиль (`users.profile_visibility = 'private'`) отдаёт 404 всем,
кроме владельца и администратора.

---

## Паттерны роутинга в контроллерах

### Базовый sub-routing
```php
$subAction = $segments[1] ?? '';

if ($subAction === 'add') {
    require ROOT . 'app/controllers/cart/add.php';
    return;  // обязательно — иначе код ниже продолжит выполнение
}

// default — страница
renderTemplate('pages/cart.tpl', [...]);
```

### Numeric-сегмент
```php
if (is_numeric($subAction)) {
    $productId = (int)$subAction;
    $action3   = $segments[3] ?? '';

    if ($action3 === 'edit') { require ...; return; }
    if ($action3 === 'delete') { require ...; return; }
}
```

### Array-маппинг (5+ sub-action)
```php
$actions = [
    'form'  => 'checkout/form.php',
    'otp'   => 'checkout/otp.php',
    'place' => 'checkout/place.php',
];

if (isset($actions[$checkoutAction])) {
    require ROOT . 'app/controllers/order/' . $actions[$checkoutAction];
} else {
    require ROOT . 'app/controllers/order/checkout.php';
}
return;
```

### Auth-защита в роутере
```php
// Публичные маршруты — ДО requireAuth()
if ($action === 'login') {
    require ROOT . 'app/controllers/auth/login.php';
    return;
}

requireAuth();  // всё ниже — только для авторизованных

if ($action === 'products') { require ...; return; }

http_response_code(404);
require ROOT . 'app/controllers/not-found.php';
```

---

## Безопасное извлечение сегментов

```php
$action    = $segments[1] ?? '';       // никогда без ??
$id        = $segments[2] ?? null;
$productId = requireNumericId($segments[1] ?? '');  // validate + abort 404
```

---

## Helper-функции (`app/core/helpers.php`)

| Функция | Описание |
|---------|----------|
| `requireNumericId($val)` | Проверяет numeric > 0, иначе abort 404, возвращает int |
| `requireFound($val)` | Abort 404 если empty |
| `abort404()` | HTTP 404 + шаблон + exit |
| `redirectTo($path)` | Редирект через HOST + exit |
| `isPost()` / `isGet()` | Проверка HTTP-метода |
| `setFlash($key, $msg)` / `getFlash($key)` | Flash-сообщения через сессию |
| `requireAuth()` / `requireUser()` | Редирект если не авторизован |
| `isAdmin()` / `isUser()` | Проверка авторизации |

---

## Частая ошибка: отсутствие `return` после `require`

```php
// Неправильно — код ниже выполнится даже для 'add'
if ($action === 'add') {
    require ROOT . 'app/controllers/cart/add.php';
}
$cart = getCart();  // выполнится для любого action!

// Правильно
if ($action === 'add') {
    require ROOT . 'app/controllers/cart/add.php';
    return;
}
```
