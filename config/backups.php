<?php

/*
Резервные копии: база и загруженные файлы одним ZIP-архивом.
Сервис — app/services/backups.php, описание модуля — .docs/modules/backups.md.

Архивы лежат в storage/backups/. Папка закрыта от веба (.htaccess в корне
и свой .htaccess внутри), скачать копию можно только из админки.
В копии — хеши паролей и настройки SMTP вместе с паролем почты:
храните скачанные архивы так же бережно, как доступ к серверу.
*/

define('BACKUP_DIR', ROOT . 'storage/backups/');

// Рабочая папка распаковки при проверке и восстановлении. Очищается сразу.
define('BACKUP_TEMP_DIR', ROOT . 'storage/temp/');

// Замок: создание и восстановление не идут параллельно.
define('BACKUP_LOCK_PATH', ROOT . 'storage/temp/backup.lock');

/*
Метка формата в manifest.json. Архив без неё — не наша копия,
даже если внутри лежат database.sqlite и uploads/.
*/
define('BACKUP_FORMAT', 'sdd-starter-backup');
define('BACKUP_FORMAT_VERSION', 1);

/*
Какие файлы допускаются в uploads/ при восстановлении. Всё остальное —
причина отклонить архив целиком: в папку загрузок, которую отдаёт
веб-сервер, не должен попасть скрипт или .htaccess.
Модуль начал принимать новый тип файлов — расширение добавляется сюда.
*/
define('BACKUP_UPLOAD_EXTENSIONS', ['webp', 'jpg', 'jpeg', 'png', 'gif', 'avif']);

/*
Пределы для архива на восстановлении — защита от zip-бомбы и мусора.
Считаются по фактически распакованным байтам, а не по заголовкам архива.
*/
define('BACKUP_MAX_ENTRIES', 50000);
define('BACKUP_MAX_UNPACKED_BYTES', 4 * 1024 * 1024 * 1024);

/*
Загрузка архива через форму упирается ещё и в upload_max_filesize
и post_max_size (.htaccess, .user.ini). Копию крупнее можно положить
в storage/backups/ по FTP или SSH — она появится в списке.
*/
define('BACKUP_MAX_UPLOAD_BYTES', 512 * 1024 * 1024);
