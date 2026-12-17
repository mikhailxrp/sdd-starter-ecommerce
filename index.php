<?php

/*
Единая точка входа. Все запросы приходят сюда через .htaccess.
Порядок подключений менять нельзя: config/app.php определяет ROOT.
*/

require __DIR__ . '/app/core/error-logger.php';
app_register_error_handlers();

require __DIR__ . '/config/app.php';

// Локальные настройки и секреты (в git не попадают) — до config/mail.php,
// чтобы перекрыть его значения по умолчанию.
if (is_file(__DIR__ . '/config/local.php')) {
    require __DIR__ . '/config/local.php';
}

require __DIR__ . '/config/mail.php';
require __DIR__ . '/config/images.php';
require __DIR__ . '/config/files.php';
require __DIR__ . '/config/backups.php';
require __DIR__ . '/config/logs.php';
require __DIR__ . '/config/database.php';

require ROOT . 'app/core/router.php';
require ROOT . 'app/core/db.php';
require ROOT . 'app/core/renderer.php';
require ROOT . 'app/core/helpers.php';
require ROOT . 'app/core/auth.php';

require ROOT . 'config/routes.php';
