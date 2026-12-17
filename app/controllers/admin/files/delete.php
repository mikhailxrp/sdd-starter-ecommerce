<?php

/*
Удаление одного файла: версии с диска и строка в files.
Используемый файл не удаляется — сначала его убирают из сущности.

back=check — вернуться в отчёт проверки целостности, откуда удаляют
записи без файлов на диске. Иначе — на список.
*/

require_once ROOT . 'app/services/images.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$file = getFileById($fileId);
requireFound($file);

$backPath = ($_POST['back'] ?? '') === 'check' ? 'admin/files/check' : 'admin/files';

if (getFileUsages($fileId) !== []) {
    setFlash('error', 'Файл используется — сначала уберите его из записи');
    redirectTo('admin/files/' . $fileId);
}

deleteStoredImage($fileId);

setFlash('success', 'Файл «' . $file['original_name'] . '» удалён');
redirectTo($backPath);
