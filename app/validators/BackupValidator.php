<?php

/*
Проверка загруженного архива резервной копии — до того, как сервис
откроет его. Здесь только то, что видно без распаковки: файл пришёл,
размер в пределе, это ZIP по содержимому. Структуру архива и базу
проверяет app/services/backups.php (checkBackupArchiveFile).

Возвращает ['backup' => 'сообщение'] или пустой массив.
*/

function validateBackupUpload(array $uploadedFile): array
{
    $limit = backupUploadLimit();
    $error = (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['backup' => 'Выберите файл архива'];
    }

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['backup' => 'Файл больше ' . formatFileSize($limit) . ' — положите его в storage/backups по FTP или SSH'];
    }

    $tmpPath = (string)($uploadedFile['tmp_name'] ?? '');

    if ($error !== UPLOAD_ERR_OK || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['backup' => 'Файл не загрузился, попробуйте ещё раз'];
    }

    if ((int)filesize($tmpPath) > $limit) {
        return ['backup' => 'Файл больше ' . formatFileSize($limit) . ' — положите его в storage/backups по FTP или SSH'];
    }

    $extension = strtolower(pathinfo((string)($uploadedFile['name'] ?? ''), PATHINFO_EXTENSION));
    $mimeType  = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);

    if ($extension !== 'zip' || !in_array($mimeType, ['application/zip', 'application/x-zip-compressed'], true)) {
        return ['backup' => 'Нужен ZIP-архив, скачанный из этого раздела'];
    }

    return [];
}

/*
Сколько реально можно загрузить формой: меньшее из предела модуля
и настроек PHP (upload_max_filesize, post_max_size).
*/
function backupUploadLimit(): int
{
    $limits = [BACKUP_MAX_UPLOAD_BYTES];

    foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
        $bytes = iniSizeToBytes((string)ini_get($setting));

        if ($bytes > 0) {
            $limits[] = $bytes;
        }
    }

    return min($limits);
}

// «20M» → 20971520. 0 — без ограничения или не задано.
function iniSizeToBytes(string $value): int
{
    $value = trim($value);

    if ($value === '' || $value === '-1') {
        return 0;
    }

    $number = (int)$value;

    return match (strtolower(substr($value, -1))) {
        'g'     => $number * 1024 * 1024 * 1024,
        'm'     => $number * 1024 * 1024,
        'k'     => $number * 1024,
        default => $number,
    };
}
