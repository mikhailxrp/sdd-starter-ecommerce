# Код для файла .htaccess

Файл **.htaccess** должен находиться в корне проекта. Он нужен для работы роутера, который настроен на работу из одной точки входа в приложение `index.php`

Прямой вызов `.php` запрещён всем файлам, кроме `index.php` и `server-check.php` (проверка сервера, закрыта ключом — `.docs/app/deployment.md`).

Директивы `php_value`/`php_flag` обёрнуты в `<IfModule mod_php.c>`: при PHP-FPM/CGI Apache их не знает и без обёртки отвечает 500 на весь сайт. Для FPM/CGI те же значения продублированы в `.user.ini` в корне — правятся парой.

```
Options -Indexes

<IfModule mod_rewrite.c>
RewriteEngine On

# Служебные папки и файлы Composer — не отдавать из браузера никогда.
# В storage/mail-log/ лежат письма со ссылками сброса пароля,
# в vendor/ — чужой код, в config/ — local.php с паролями.
RewriteRule ^(storage|vendor|config|database|deploy)(/|$) - [F,L]
RewriteRule ^composer\.(json|lock)$ - [F,L]

# Скрытые файлы и папки (.git, .claude, .codex, .gitignore, .user.ini, .DS_Store…)
# не отдавать из браузера. Apache по умолчанию закрывает только .ht*, а через
# /.git/config и соседние файлы можно выкачать весь репозиторий вместе с историей.
# Найдено server-check.php. .well-known/ оставлен открытым — через него
# выпускается SSL-сертификат Let's Encrypt.
RewriteRule (^|/)\.(?!well-known/) - [F,L]

# Serve existing files and directories directly (assets, uploads, etc.)
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d

# Route everything else through index.php
RewriteRule ^(.*)$ index.php [QSA,L]
</IfModule>

# Security: deny access to sensitive files
<FilesMatch "\.(sqlite|sql|log|md|tpl)$">
    Require all denied
</FilesMatch>

# Security: deny direct access to PHP files outside root.
# Исключения: index.php (точка входа) и server-check.php (проверка сервера,
# закрыта ключом SERVER_CHECK_KEY — см. .docs/app/deployment.md).
<FilesMatch "^(?!(index|server-check)\.php$).*\.php$">
    Require all denied
</FilesMatch>

# Caching for static assets
<IfModule mod_headers.c>
    # JS/CSS: всегда ревалидировать по ETag (304, если не изменился).
    # Гарантирует свежесть ES-модулей (assets/js/modules/*), которые
    # ?v= на точке входа main.js не бустит.
    <FilesMatch "\.(js|css)$">
        Header set Cache-Control "no-cache"
    </FilesMatch>

    # Изображения и шрифты меняются редко и обычно с новым именем —
    # кэшируем на 30 дней.
    <FilesMatch "\.(jpe?g|png|gif|webp|svg|ico|woff2?|ttf|eot)$">
        Header set Cache-Control "public, max-age=2592000"
    </FilesMatch>
</IfModule>

# PHP settings — только когда PHP работает модулем Apache (mod_php).
# При PHP-FPM/CGI директива php_value для Apache неизвестна и без обёртки
# роняет весь сайт в 500. Там эти же значения берутся из .user.ini —
# при правке меняй оба файла.
<IfModule mod_php.c>
    php_flag display_errors Off
    php_value upload_max_filesize 20M
    php_value post_max_size 25M
    php_value max_file_uploads 20
</IfModule>
```

---

## `uploads/.htaccess`

Второй файл — в папке загрузок. Из `uploads/` отдаётся только статика:
скрипты не выполняются и не отдаются, даже если такой файл туда попадёт.
Корневой `.htaccess` и так закрывает все `.php`, кроме точек входа; этот
файл добавляет запрет на остальные исполняемые расширения и выключает
PHP-движок для папки.

```
<FilesMatch "\.(?i:php\d?|phtml|phar|pht|pl|py|cgi|sh|shtml|htaccess)$">
    Require all denied
</FilesMatch>

<IfModule mod_php.c>
    php_flag engine off
</IfModule>
```

Файл в git (исключение `!uploads/.htaccess` в `.gitignore`) и выкладывается
вместе с проектом. Под nginx он не работает — там скрипты из `uploads/`
не выполняются, потому что в конфиге PHP передаётся только `index.php`
и `server-check.php` (см. `.docs/app/deployment.md`).
