<?php

/*
Карточка файла: версии на диске, метаданные, где используется.
$fileId уже проверен под-роутером через requireNumericId().
*/

require_once ROOT . 'app/services/images.php';

$file = getFileById($fileId);
requireFound($file);

$variants = getStoredFileVariants((string)$file['variants']);

renderTemplate('admin/pages/files/view.tpl', [
    'file'          => $file,
    'variants'      => $variants,
    'preview'       => getFilePreviewImage((string)$file['variants']),
    'usages'        => getFileUsages($fileId),
    'uploaderEmail' => $file['uploaded_by'] !== null ? getFileUploaderEmail((int)$file['uploaded_by']) : '',
    'diskBytes'     => array_sum(array_map(fn($variant) => (int)$variant['bytes'], $variants)),
    'missingCount'  => count(array_filter($variants, fn($variant) => $variant['bytes'] === null)),
    'error'         => getFlash('error'),
]);
