# Templates

Шаблоны — `.tpl`-файлы с чистым PHP. Рендер через
`renderTemplate(string $template, array $data)` (`app/core/renderer.php`).
Путь — относительно `templates/`. Ключи `$data` становятся переменными
через `extract()`.

```php
renderTemplate('pages/blog/list.tpl', ['posts' => $posts]);
// внутри шаблона доступна переменная $posts
```

---

## Структура `templates/`

```
templates/
├── partials/     — head, header, footer публичной части
├── components/   — переиспользуемые UI-блоки (responsive-image.tpl, theme-init.tpl)
├── pages/        — страницы публичной части, точка входа для renderTemplate()
│   ├── home.tpl
│   ├── 404.tpl
│   └── blog/
│       ├── list.tpl
│       ├── view.tpl
│       └── form.tpl
└── admin/        — ВСЕ шаблоны админки, только здесь
    ├── partials/   — head, header, sidebar админки
    ├── components/ — переиспользуемые блоки админки
    └── pages/      — страницы админки
        └── blog/
            ├── list.tpl
            └── form.tpl
```

`layouts/` не используем — компоновка собирается из partials.

### Правило админки — без исключений

Всё, что относится к админке, живёт в `templates/admin/` с той же разбивкой
`partials/ components/ pages/`. Админский шаблон не кладётся в `templates/pages/`,
`templates/components/` или `templates/partials/`, публичный — не кладётся
в `templates/admin/`.

```php
// Правильно
renderTemplate('admin/pages/blog/list.tpl', $data);

// Неправильно
renderTemplate('pages/admin/blog/list.tpl', $data);
```

У админки собственные `partials/` — своя шапка, своё меню. Не переиспользуй
публичный `header.tpl` в админке и наоборот.

---

## Partials

Подключаются через `include ROOT . 'templates/partials/...'`.

**head.tpl** — содержимое `<head>`: мета, `<title>`, фавиконки из `assets/favicon/`, подключение `main.css`
и синхронный скрипт темы. Читает `$pageTitle` и `$pageDescription`.

**header.tpl** — шапка сайта: логотип, навигация, переключатель темы.

**footer.tpl** — подвал + подключение `main.js` как ES-модуля.

**components/theme-init.tpl** — синхронный скрипт, который ставит класс
`.dark-mode` на `<html>` до первой отрисовки. Подключается из `head.tpl`.

**components/responsive-image.tpl** — `<img srcset sizes>` для загруженной
картинки. Данные — из `getImageVariant()` сервиса `images.php`, готовит
их контроллер. Перед `include` задаются `$image`, `$imageAlt`, `$imageClass`,
`$imageSizes` (ширина картинки в вёрстке) и `$imagePriority`
(`true` — первый экран: без `lazy`, с `fetchpriority="high"`).
Подробно — `.docs/modules/images.md`.

### Скелет страницы

```php
<?php $pageTitle = 'Записи — ' . APP_NAME; ?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/partials/header.tpl'; ?>

	<main class="page">
		<section class="section">
			<div class="container">
				<!-- контент -->
			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/partials/footer.tpl'; ?>
</body>

</html>
```

---

## Безопасность вывода

| Что выводим | Как |
|-------------|-----|
| Строки из БД и `$_POST`/`$_GET` | `<?= e($value) ?>` |
| Числа | `<?= (int)$value ?>` — без `e()` |
| Цены | `<?= formatPrice((int)$price) ?>` |
| Ссылки | `href="<?= HOST ?>blog"` |
| Пути к ассетам | `src="<?= asset('assets/js/main.js') ?>"` |
| Строки в JS-контексте | `json_encode($value, JSON_HEX_TAG \| JSON_HEX_AMP)` |

`e()` = `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.

---

## Паттерны шаблона

### Компонент в цикле
```php
<?php foreach ($posts as $post): ?>
	<?php include ROOT . 'templates/components/post-card.tpl'; ?>
<?php endforeach; ?>
```

### Nullsafe
```php
<?= e($pageTitle ?? APP_NAME) ?>
value="<?= e($input['title'] ?? '') ?>"
```

### Flash-сообщение
```php
<?php if ($success !== null): ?>
	<p class="alert alert--success" role="status"><?= e($success) ?></p>
<?php endif; ?>
```

### Поле формы с ошибкой
```php
<div class="form__row">
	<label class="form__label" for="title">Заголовок</label>
	<input class="input" type="text" id="title" name="title" value="<?= e($input['title']) ?>">
	<?php if (isset($errors['title'])): ?>
		<p class="form__error" role="alert"><?= e($errors['title']) ?></p>
	<?php endif; ?>
</div>
```

### Форма
```php
<form class="form" method="post" action="<?= HOST ?>blog/create">
	<?= csrfField() ?>
	...
</form>
```

`action` — через `HOST`. `enctype="multipart/form-data"` — только при загрузке
файлов. `csrfField()` — в каждой POST-форме, без исключений.

---

## HTML-конвенции

- CSS-классы — только BEM: `block__element`, `block--modifier`
- `loading="lazy"` на всех `<img>`, кроме первой видимой
- `alt` на всех изображениях, через `e()`
- `aria-label` на иконочных кнопках, `role="alert"` на ошибках
- data-атрибуты для JS-хуков: `data-theme-toggle`, `data-confirm`
- Отступы — табы (см. `.editorconfig`)

Подробнее — `.docs/specs/html.md`.

---

## Что запрещено в шаблонах

SQL, вызовы моделей, вызовы сервисов, работа с сессиями, редиректы,
inline-стили и inline-скрипты.

---

## Helper-функции и константы, доступные в шаблоне

| | |
|---|---|
| `e(string $v): string` | XSS-экранирование |
| `asset(string $path): string` | URL ассета с cache-busting |
| `formatPrice(int $v): string` | Форматирование цены |
| `pluralRu(int $n, ...): string` | Склонение по числу |
| `csrfField(): string` | Скрытое поле с CSRF-токеном |
| `ROOT` | Файловые пути: `ROOT . 'templates/...'` |
| `HOST` | URL-ссылки: `HOST . 'blog'` |
| `APP_NAME` | Название проекта |
