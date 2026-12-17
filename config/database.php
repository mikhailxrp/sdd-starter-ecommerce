<?php

/*
Путь к файлу базы. Больше здесь ничего нет.

Структуру создают миграции из database/migrations/ — их накатывает migrate.php
(`php migrate.php` в консоли или /migrate.php?key=КЛЮЧ в браузере). Приложение
схему не трогает: getDB() только подключается и проверяет, что все миграции
применены.

Как менять схему — .docs/app/database-schema.md.
*/

define('DB_PATH', ROOT . 'database/database.sqlite');
define('MIGRATIONS_DIR', ROOT . 'database/migrations/');
