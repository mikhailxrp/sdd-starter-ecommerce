<?php

/*
Удалить журнал за один день.
*/

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

if (deleteErrorLog($logDate)) {
    setFlash('success', 'Журнал за ' . formatErrorLogDate($logDate) . ' удалён');
} else {
    setFlash('error', 'Журнал не найден — возможно, он уже удалён');
}

redirectTo('admin/logs');
