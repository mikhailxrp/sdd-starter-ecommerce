# Models

Модели — обычные PHP-файлы с глобальными функциями. Один файл = одна таблица/сущность.

**Файлы:** `app/models/`
**DB-соединение:** `getDB()` из `app/core/db.php` — singleton через `static`, FETCH_ASSOC, ERRMODE_EXCEPTION.

---

## Принципы

- Нет классов, нет ORM — только функции
- Только PDO с параметрами — никакой конкатенации SQL
- `LIMIT`/`OFFSET` — обязательно через `bindValue(..., PDO::PARAM_INT)`, иначе SQLite игнорирует
- Возвращают данные, не рендерят и не делают редиректы
- Не вызывают сервисы (email, файлы) — только хранилище данных

---

## Именование функций

| Операция | Паттерн | Пример |
|----------|---------|--------|
| Список | `getAll{Entities}()` | `getAllProducts()` |
| По ID | `get{Entity}ById()` | `getProductById()` |
| По полю | `get{Entity}By{Field}()` | `getUserByEmail()` |
| Связанные | `get{Entities}By{Parent}Id()` | `getImagesByProductId()` |
| Создать | `create{Entity}()` | `createProduct()` |
| Обновить | `update{Entity}()` | `updateProduct()` |
| Обновить поле | `update{Entity}{Field}()` | `updateProductCoverImage()` |
| Удалить | `delete{Entity}()` | `deleteProduct()` |
| Посчитать | `count{Entities}()` | `countProducts()` |

---

## Возвращаемые значения

| Ситуация | Тип |
|----------|-----|
| Список | `array` — всегда массив, пустой если ничего нет |
| Одна запись, может не существовать | `array\|false` — через `fetch()` |
| То же, но null вместо false | `?array` — `fetch() ?: null` |
| ID созданной записи | `int` — `(int)$db->lastInsertId()` |
| Без результата | `void` |
| ID файла при удалении | берётся из записи до `DELETE`, файлы удаляет сервис |

---

## Ключевые правила PDO

```php
// LIMIT/OFFSET — только bindValue с PARAM_INT
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

// create — возвращает int
return (int)$db->lastInsertId();

// Файлы на диске модель не трогает. Сущность хранит ID из таблицы files
// (posts.cover_file_id), контроллер после удаления записи зовёт сервис:
//     deletePost($postId);
//     deleteStoredImage((int)$post['cover_file_id']);
// Картинка для шаблона — JOIN на files: files.variants AS cover_variants.

// count — query() для простых без параметров
return (int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn();

// datetime — встроенная функция SQLite
VALUES (:name, datetime('now'))
```

---

## Сессионная модель

`CartModel` не использует БД — работает с `$_SESSION['cart']`.
Ключ корзины: `product_id:size` (один товар в разных размерах — отдельные строки).
Принцип тот же: глобальные функции в отдельном файле.

---

## Что запрещено

- Конкатенация в SQL: `'WHERE id = ' . $id` — никогда
- `renderTemplate()`, `redirectTo()`, работа с `$_POST`/`$_GET`
- Вызовы сервисов (EmailService, UploadService)
- Транзакции между несколькими сущностями — управляются из сервиса/контроллера
