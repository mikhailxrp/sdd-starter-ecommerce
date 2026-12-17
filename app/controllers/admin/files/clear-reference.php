<?php

/*
Обнуление битой ссылки: сущность ссылается на files.id, которого нет.
Обнуляется, только если ссылка всё ещё битая — иначе можно стереть
рабочую обложку.
*/

require_once ROOT . 'app/models/files.php';

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

$referenceIndex = (int)($_POST['reference'] ?? -1);
$entityId       = (int)($_POST['entity_id'] ?? 0);
$fileId         = (int)($_POST['file_id'] ?? 0);

$isBroken = false;

foreach (getBrokenFileReferences() as $broken) {
    if ($broken['reference'] === $referenceIndex && $broken['entity_id'] === $entityId && $broken['file_id'] === $fileId) {
        $isBroken = true;
        break;
    }
}

if ($isBroken) {
    clearFileReference($referenceIndex, $entityId, $fileId);
    setFlash('success', 'Ссылка на файл #' . $fileId . ' убрана');
} else {
    setFlash('error', 'Ссылка уже не битая — ничего не изменено');
}

redirectTo('admin/files/check');
