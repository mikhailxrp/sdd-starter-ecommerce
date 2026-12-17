<?php

/*
Удалить все дневные журналы ошибок. Новые записи появятся
в файле за сегодня при следующей ошибке.
*/

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$deleted = deleteAllErrorLogs();

if ($deleted > 0) {
    setFlash('success', 'Удалено журналов: ' . $deleted);
} else {
    setFlash('error', 'Удалять нечего — журналов нет');
}

redirectTo('admin/logs');
