<?php

/*
Раздел «Система»: подходит ли PHP сервера под проект — версия
и нужные расширения со статусом у каждого. Только чтение.
Защита — в под-роутере app/controllers/admin/index.php.

Полная проверка хостинга (права на папки, .htaccess, SMTP) —
server-check.php, см. .docs/app/deployment.md.
*/

require ROOT . 'app/services/server-requirements.php';

renderTemplate('admin/pages/system.tpl', [
    'report' => getServerRequirementsReport(),
]);
