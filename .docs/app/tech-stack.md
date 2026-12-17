# Tech Stack

## Backend
- PHP 8.x
- SQLite
- PDO
- Router
- MVC
- Templates with .tpl

## Frontend
- HTML
- CSS
- Native JavaScript (ES modules)
- JS-библиотеки — допускаются при необходимости, подключаются как ES-модули (скачиваются локально, не через CDN)

## Editor (опционально)
- Editor.js — единственная допустимая внешняя библиотека для rich-text.
  Подключается локально из `assets/js/vendor/`, не через CDN.
  Если проекту редактор не нужен — раздел не используется.

## Composer
- Только PHP-библиотеки, без которых не обойтись. Сейчас — `phpmailer/phpmailer` (SMTP, см. `.docs/integrations/smtp.md`)
- `composer.json` и `composer.lock` — в git, `vendor/` — нет; после клонирования `composer install`
- `vendor/` закрыт из браузера в `.htaccess`
- `composer.json` — единственный список требований к серверу: версия PHP и расширения (`"ext-…": "*"`). Новое расширение в коде → строка в `composer.json` и `composer update --lock`. По нему же работает `server-check.php` (см. `.docs/app/deployment.md`)

## Images
- GD library
- Uploads: JPG / PNG / WebP accepted, all generated versions saved as WebP
- SVG for icons and vector graphics

## Project rules
- no frontend frameworks
- no Tailwind
- no SCSS
- no jQuery
- no ORM
- no complex OOP except PDO or external libraries

## CSS rules
- BEM naming
- CSS imports
- base / blocks / sections / utils
- nested media queries inside selectors

## Database
- SQLite only for current phase

## Upload rules
- image validation required
- generate 2x versions for retina where needed
- sanitize file names

## Что используем

- PHP
- SQLite
- PDO
- MVC
- шаблоны `.tpl`
- Editor.js
- GD
- SVG
- native JS
- CSS + BEM

## Что не используем

Это критически важно. Часто именно этого не хватает.

Например:

- не используем React
- не используем Tailwind
- не используем SCSS
- не используем jQuery
- не используем ORM
- не используем Composer-пакеты без необходимости
- не используем сложный ООП в бизнес-логике
- не используем MySQL на этапе MVP
- не используем внешние UI-библиотеки

Раздел “не используем” делает поведение LLM заметно стабильнее.