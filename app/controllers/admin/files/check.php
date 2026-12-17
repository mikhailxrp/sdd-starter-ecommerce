<?php

/*
Проверка целостности: отчёт о расхождениях между таблицей files,
папкой загрузок и ссылками сущностей. Сам ничего не меняет —
каждое расхождение исправляется своей кнопкой.
*/

require_once ROOT . 'app/services/images.php';

$missingRecords = findFileRecordsWithMissingFiles();
$counts         = countFileUsages(array_column($missingRecords, 'id'));

foreach ($missingRecords as &$record) {
    $record['usages'] = $counts[(int)$record['id']] > 0 ? getFileUsages((int)$record['id']) : [];
}
unset($record);

renderTemplate('admin/pages/files/check.tpl', [
    'missingRecords'   => $missingRecords,
    'orphanUploads'    => findOrphanUploads(),
    'brokenReferences' => getBrokenFileReferences(),
    'success'          => getFlash('success'),
    'error'            => getFlash('error'),
]);
