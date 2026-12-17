<?php

/*
Проверка загруженного изображения до обработки. Общая для всех модулей:
ограничения берутся из пресета в config/images.php.

Принимает элемент $_FILES и имя пресета, возвращает массив ошибок
вида ['file' => 'сообщение']. Пустой массив — файл можно обрабатывать.
«Файл не выбран» — не ошибка валидатора: обложка необязательна,
поэтому это решает контроллер через isImageUploadEmpty().

Тип файла определяется по содержимому (finfo, getimagesize),
а не по тому, что прислал браузер.
*/

require_once ROOT . 'app/services/images.php';

function isImageUploadEmpty(array $uploadedFile): bool
{
    return (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE;
}

function validateImageUpload(array $uploadedFile, string $presetName): array
{
    $preset = IMAGE_PRESETS[$presetName];
    $error  = (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['file' => 'Файл слишком большой: не больше ' . formatFileSize(IMAGE_MAX_UPLOAD_BYTES)];
    }

    if ($error !== UPLOAD_ERR_OK) {
        return ['file' => 'Файл не загрузился, попробуйте ещё раз'];
    }

    $tmpPath = (string)($uploadedFile['tmp_name'] ?? '');

    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['file' => 'Файл не загрузился, попробуйте ещё раз'];
    }

    if ((int)filesize($tmpPath) > IMAGE_MAX_UPLOAD_BYTES) {
        return ['file' => 'Файл слишком большой: не больше ' . formatFileSize(IMAGE_MAX_UPLOAD_BYTES)];
    }

    $extension = strtolower(pathinfo((string)($uploadedFile['name'] ?? ''), PATHINFO_EXTENSION));

    if (!in_array($extension, IMAGE_ALLOWED_EXTENSIONS, true)) {
        return ['file' => 'Подходят только JPG, PNG и WebP'];
    }

    $mimeType  = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
    $imageInfo = @getimagesize($tmpPath);

    if (!in_array($mimeType, IMAGE_ALLOWED_TYPES, true) || $imageInfo === false || $imageInfo['mime'] !== $mimeType) {
        return ['file' => 'Файл не похож на изображение JPG, PNG или WebP'];
    }

    [$width, $height] = $imageInfo;

    if ($width * $height > IMAGE_MAX_SOURCE_PIXELS) {
        return ['file' => 'Изображение слишком большое по размеру в пикселях, уменьшите его'];
    }

    // Фото с телефона лежит в файле боком, а поворот записан в EXIF.
    // Минимальный размер сверяем с тем, как картинка будет стоять.
    if ($mimeType === 'image/jpeg' && readJpegOrientation($tmpPath) >= 5) {
        [$width, $height] = [$height, $width];
    }

    if ($width < $preset['min_width'] || $height < $preset['min_height']) {
        return ['file' => 'Изображение слишком маленькое: нужно не меньше '
            . $preset['min_width'] . '×' . $preset['min_height'] . ' px, сейчас ' . $width . '×' . $height];
    }

    return [];
}
