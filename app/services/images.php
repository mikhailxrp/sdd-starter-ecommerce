<?php

/*
Загрузка и нарезка изображений. Общий сервис для всех модулей:
модуль передаёт файл и имя пресета из config/images.php и получает
ID записи в таблице files. Описание — .docs/modules/images.md.

Что происходит с файлом:
1. Исходник открывается через GD, фото с телефона разворачивается по EXIF.
2. Для каждой версии пресета и каждой плотности (1x, 2x) исходник
   режется по центру под пропорцию версии и сжимается или растягивается
   до её размера — без полей, как background-size: cover.
3. Версии сохраняются в WebP с качеством из пресета, какой бы формат
   ни загрузили. Пересохранение через GD стирает EXIF, включая геометку.
4. Набор путей пишется в files.variants, исходник не сохраняется.

Файл до вызова уже проверен validateImageUpload().
*/

require_once ROOT . 'app/models/files.php';

/*
Возвращает ID записи в files или 0, если GD не смог прочитать или записать
картинку (битый файл, нехватка памяти, нет прав на папку). Подробности — в логе.
*/
function storeUploadedImage(array $uploadedFile, string $presetName, int $uploadedBy): int
{
    $preset   = IMAGE_PRESETS[$presetName];
    $tmpPath  = (string)$uploadedFile['tmp_name'];
    $mimeType = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);

    $source = openSourceImage($tmpPath, $mimeType);

    if ($source === null) {
        app_write_error_log('Image', 'GD не смог открыть загруженный файл', __FILE__, __LINE__);
        return 0;
    }

    $relativeDir = IMAGE_UPLOAD_DIR . $preset['module'] . '/' . date('Y') . '/' . date('m') . '/';

    if (!is_dir(ROOT . $relativeDir) && !mkdir(ROOT . $relativeDir, 0755, true)) {
        app_write_error_log('Image', 'Не удалось создать папку ' . $relativeDir, __FILE__, __LINE__);
        return 0;
    }

    $baseName    = bin2hex(random_bytes(8));
    $variants    = [];
    $savedPaths  = [];
    $storedBytes = 0;

    foreach ($preset['variants'] as $variantName => $size) {
        $variants[$variantName] = ['width' => $size['width'], 'height' => $size['height'], 'files' => []];

        foreach (IMAGE_DENSITIES as $density) {
            $relativePath = $relativeDir . $baseName . '-' . $variantName . '@' . $density . 'x.webp';
            $resized      = cropImageToCover($source, $size['width'] * $density, $size['height'] * $density);

            if (!saveImageFile($resized, ROOT . $relativePath, $preset)) {
                app_write_error_log('Image', 'Не удалось сохранить ' . $relativePath, __FILE__, __LINE__);
                removeImageFiles($savedPaths);
                return 0;
            }

            $savedPaths[] = $relativePath;
            $storedBytes += (int)filesize(ROOT . $relativePath);
            $variants[$variantName]['files'][(string)$density] = $relativePath;
        }
    }

    try {
        return createFileRecord([
            'module'        => $preset['module'],
            'preset'        => $presetName,
            'original_name' => mb_substr(basename((string)$uploadedFile['name']), 0, 255),
            'mime_type'     => $mimeType,
            'stored_bytes'  => $storedBytes,
            'variants'      => json_encode($variants, JSON_UNESCAPED_SLASHES),
            'uploaded_by'   => $uploadedBy > 0 ? $uploadedBy : null,
        ]);
    } catch (Throwable $exception) {
        removeImageFiles($savedPaths);
        throw $exception;
    }
}

/*
Удаляет все версии с диска и запись из files. Отсутствие записи — не ошибка:
удалять нечего.
*/
function deleteStoredImage(int $fileId): void
{
    $file = getFileById($fileId);

    if ($file === false) {
        return;
    }

    $paths = [];

    foreach (decodeImageVariants((string)$file['variants']) as $variant) {
        foreach ($variant['files'] as $relativePath) {
            $paths[] = $relativePath;
        }
    }

    removeImageFiles($paths);
    deleteFileRecord($fileId);
}

/*
Данные одной версии для разметки <img>:
src — файл 1x, srcset — все плотности с шириной файла в пикселях (400w, 800w),
width/height — пропорция, чтобы браузер держал место до загрузки.
null — изображения нет или у него нет такой версии.
*/
function getImageVariant(?string $variantsJson, string $variantName): ?array
{
    if ($variantsJson === null || $variantsJson === '') {
        return null;
    }

    $variant = decodeImageVariants($variantsJson)[$variantName] ?? null;

    if ($variant === null || !isset($variant['files']['1'])) {
        return null;
    }

    $srcset = [];

    foreach ($variant['files'] as $density => $relativePath) {
        $srcset[] = HOST . $relativePath . ' ' . ((int)$variant['width'] * (int)$density) . 'w';
    }

    return [
        'src'    => HOST . $variant['files']['1'],
        'srcset' => implode(', ', $srcset),
        'width'  => (int)$variant['width'],
        'height' => (int)$variant['height'],
    ];
}

function decodeImageVariants(string $variantsJson): array
{
    $variants = json_decode($variantsJson, true);

    return is_array($variants) ? $variants : [];
}

/*
Ориентация из EXIF: 1 — как есть, 3 — вверх ногами, 6 и 8 — на боку.
5 и 7 — отражённые варианты боковых. Нет EXIF или расширения exif — 1.
*/
function readJpegOrientation(string $path): int
{
    if (!function_exists('exif_read_data')) {
        return 1;
    }

    $exif = @exif_read_data($path);

    return (int)($exif['Orientation'] ?? 1);
}

function openSourceImage(string $path, string $mimeType): ?GdImage
{
    $image = match ($mimeType) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png'  => @imagecreatefrompng($path),
        'image/webp' => @imagecreatefromwebp($path),
        default      => false,
    };

    if ($image === false) {
        return null;
    }

    if ($mimeType === 'image/jpeg') {
        $image = applyExifOrientation($image, readJpegOrientation($path));
    }

    return $image;
}

/*
Поворот по EXIF Orientation. imagerotate() крутит против часовой,
поэтому поворот по часовой — отрицательный угол.
*/
function applyExifOrientation(GdImage $image, int $orientation): GdImage
{
    $rotation = match ($orientation) {
        3       => 180,
        5, 6    => -90,
        7, 8    => 90,
        default => 0,
    };

    if ($rotation !== 0) {
        $image = imagerotate($image, $rotation, 0);
    }

    if (in_array($orientation, [2, 5, 7], true)) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    }

    if ($orientation === 4) {
        imageflip($image, IMG_FLIP_VERTICAL);
    }

    return $image;
}

/*
Вырезает из центра исходника область с пропорцией цели и приводит её
к размеру цели. Исходник меньше цели растягивается.
*/
function cropImageToCover(GdImage $source, int $targetWidth, int $targetHeight): GdImage
{
    $sourceWidth  = imagesx($source);
    $sourceHeight = imagesy($source);

    $scale      = max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
    $cropWidth  = min($sourceWidth, (int)round($targetWidth / $scale));
    $cropHeight = min($sourceHeight, (int)round($targetHeight / $scale));
    $cropX      = intdiv($sourceWidth - $cropWidth, 2);
    $cropY      = intdiv($sourceHeight - $cropHeight, 2);

    $target = imagecreatetruecolor($targetWidth, $targetHeight);

    // Прозрачность PNG и WebP сохраняется: холст сначала заливается прозрачным.
    imagealphablending($target, false);
    imagesavealpha($target, true);
    imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));

    imagecopyresampled(
        $target, $source,
        0, 0, $cropX, $cropY,
        $targetWidth, $targetHeight, $cropWidth, $cropHeight
    );

    return $target;
}

function saveImageFile(GdImage $image, string $path, array $preset): bool
{
    return imagewebp($image, $path, $preset['webp_quality'] ?? IMAGE_DEFAULT_WEBP_QUALITY);
}

/*
Удаляет файлы только внутри папки загрузок — путь из БД не должен
уметь выйти за её пределы.
*/
function removeImageFiles(array $relativePaths): void
{
    foreach ($relativePaths as $relativePath) {
        $relativePath = (string)$relativePath;

        if (!isUploadPathSafe($relativePath)) {
            continue;
        }

        if (is_file(ROOT . $relativePath)) {
            unlink(ROOT . $relativePath);
        }
    }
}

/*
── Файловый менеджер ──────────────────────────────────────────────────
Данные о версиях на диске и сверка папки загрузок с таблицей files.
Описание — .docs/modules/file-manager.md.
*/

/*
Все файлы версий из files.variants по строкам: версия, плотность,
размер в пикселях, путь, ссылка, вес на диске. Нет файла — bytes = null.
*/
function getStoredFileVariants(string $variantsJson): array
{
    $rows = [];

    foreach (decodeImageVariants($variantsJson) as $variantName => $variant) {
        foreach ((array)($variant['files'] ?? []) as $density => $relativePath) {
            $relativePath = (string)$relativePath;
            $isSafe       = isUploadPathSafe($relativePath);

            $rows[] = [
                'name'    => (string)$variantName,
                'density' => (int)$density,
                'width'   => (int)($variant['width'] ?? 0) * (int)$density,
                'height'  => (int)($variant['height'] ?? 0) * (int)$density,
                'path'    => $relativePath,
                'url'     => $isSafe ? HOST . $relativePath : '',
                'bytes'   => $isSafe && is_file(ROOT . $relativePath) ? (int)filesize(ROOT . $relativePath) : null,
            ];
        }
    }

    return $rows;
}

/*
Превью для менеджера — самая мелкая версия файла в разметке <img srcset>.
null — у файла нет версий-картинок (не изображение) или они пропали
с диска: шаблон рисует иконку вместо битой картинки.
*/
function getFilePreviewImage(string $variantsJson): ?array
{
    $variants = decodeImageVariants($variantsJson);

    uasort($variants, fn($a, $b) => (int)($a['width'] ?? 0) <=> (int)($b['width'] ?? 0));

    foreach ($variants as $variantName => $variant) {
        $firstPath = (string)($variant['files']['1'] ?? '');

        if (!isUploadPathSafe($firstPath) || !is_file(ROOT . $firstPath)) {
            continue;
        }

        $image = getImageVariant($variantsJson, (string)$variantName);

        if ($image !== null) {
            return $image;
        }
    }

    return null;
}

// Путь из БД или с диска лежит внутри папки загрузок и не выходит за неё.
function isUploadPathSafe(string $relativePath): bool
{
    return str_starts_with($relativePath, IMAGE_UPLOAD_DIR) && !str_contains($relativePath, '..');
}

/*
Все файлы в папке загрузок, пути относительно ROOT. Служебные
.gitkeep и .htaccess пропускаются, по ссылкам-симлинкам обход не идёт.
*/
function scanUploadedFiles(): array
{
    $rootDir = ROOT . IMAGE_UPLOAD_DIR;

    if (!is_dir($rootDir)) {
        return [];
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS)
    );

    $paths = [];

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink() || in_array($file->getFilename(), ['.gitkeep', '.htaccess'], true)) {
            continue;
        }

        $relativePath = IMAGE_UPLOAD_DIR . str_replace('\\', '/', substr($file->getPathname(), strlen($rootDir)));
        $paths[]      = $relativePath;
    }

    sort($paths);

    return $paths;
}

/*
Записи files, у которых на диске нет хотя бы одного файла версии.
missing — пути отсутствующих файлов.
*/
function findFileRecordsWithMissingFiles(): array
{
    $result = [];

    foreach (getAllFileRecords() as $record) {
        $missing = [];

        foreach (getStoredFileVariants((string)$record['variants']) as $variant) {
            if ($variant['bytes'] === null) {
                $missing[] = $variant['path'];
            }
        }

        if ($missing !== []) {
            $record['missing'] = $missing;
            $result[]          = $record;
        }
    }

    return $result;
}

/*
Файлы в папке загрузок, которых нет ни в одной записи files:
[['path', 'url', 'bytes'], ...].
*/
function findOrphanUploads(): array
{
    $known = [];

    foreach (getAllFileRecords() as $record) {
        foreach (getStoredFileVariants((string)$record['variants']) as $variant) {
            $known[$variant['path']] = true;
        }
    }

    $orphans = [];

    foreach (scanUploadedFiles() as $relativePath) {
        if (isset($known[$relativePath])) {
            continue;
        }

        $orphans[] = [
            'path'  => $relativePath,
            'url'   => HOST . $relativePath,
            'bytes' => (int)filesize(ROOT . $relativePath),
        ];
    }

    return $orphans;
}

/*
Удаляет файл-сироту. Путь из запроса принимается, только если он есть
в свежем списке сирот, — так удалить чужой или используемый файл нельзя.
*/
function deleteOrphanUpload(string $relativePath): bool
{
    foreach (findOrphanUploads() as $orphan) {
        if ($orphan['path'] === $relativePath) {
            removeImageFiles([$relativePath]);
            return true;
        }
    }

    return false;
}

/*
Все файлы-сироты одним ZIP-архивом. Возвращает абсолютный путь
к временному файлу в storage/temp — вызывающий отдаёт его в браузер
и удаляет. Сирот нет — вернётся null, архивировать нечего.

Пути внутри архива относительные, от корня проекта: распаковка
поверх проекта вернёт файлы ровно туда, откуда они взяты.
*/
function createOrphanUploadsArchive(): ?string
{
    $orphans = findOrphanUploads();

    if ($orphans === []) {
        return null;
    }

    $tempDir = ROOT . 'storage/temp';

    if (!is_dir($tempDir)) {
        return null;
    }

    $archivePath = $tempDir . '/orphan-uploads-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
    $zip         = new ZipArchive();

    if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return null;
    }

    foreach ($orphans as $orphan) {
        if (!is_file(ROOT . $orphan['path'])) {
            continue;
        }

        $zip->addFile(ROOT . $orphan['path'], $orphan['path']);
    }

    $added = $zip->numFiles;
    $zip->close();

    if ($added === 0) {
        unlink($archivePath);
        return null;
    }

    return $archivePath;
}

/*
Удаление всех файлов-сирот разом. Список берётся заново в момент
вызова, а не из формы: файл, который успели учесть в files, пока
открыта страница, не удалится. Возвращает число удалённых.
*/
function deleteAllOrphanUploads(): int
{
    $paths = array_column(findOrphanUploads(), 'path');

    removeImageFiles($paths);

    return count($paths);
}
