<?php

/*
Редактирование статической страницы. $pageId уже проверен под-роутером
через requireNumericId().

Обложка: новый файл заменяет старую, галочка cover_remove убирает её.
Старые версии удаляются с диска только после того, как страница сохранена.
*/

require ROOT . 'app/models/pages.php';
require ROOT . 'app/validators/PageValidator.php';
require_once ROOT . 'app/validators/ImageValidator.php';
require_once ROOT . 'app/services/images.php';

$page = getPageById($pageId);
requireFound($page);

$errors      = [];
$coverNotice = '';
$input       = [
    'title'   => (string)$page['title'],
    'slug'    => (string)$page['slug'],
    'excerpt' => (string)$page['excerpt'],
    'content' => (string)$page['content'],
    'status'  => (string)$page['status'],
];

if (isPostTooLarge()) {
    $errors['cover'] = 'Файл слишком большой: не больше ' . formatFileSize(IMAGE_MAX_UPLOAD_BYTES);
} elseif (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $input = [
        'title'   => trim($_POST['title'] ?? ''),
        'slug'    => trim($_POST['slug'] ?? ''),
        'excerpt' => postText('excerpt'),
        'content' => postText('content'),
        'status'  => trim($_POST['status'] ?? 'draft'),
    ];

    $coverUpload = $_FILES['cover'] ?? [];
    $hasCover    = !isImageUploadEmpty($coverUpload);
    $removeCover = isset($_POST['cover_remove']);
    $errors      = validatePageData($input);

    if ($hasCover) {
        $coverErrors = validateImageUpload($coverUpload, 'page_cover');

        if (!empty($coverErrors)) {
            $errors['cover'] = $coverErrors['file'];
        }
    }

    $coverFileId = 0;

    if (empty($errors) && $hasCover) {
        $coverFileId = storeUploadedImage($coverUpload, 'page_cover', currentUserId());

        if ($coverFileId === 0) {
            $errors['cover'] = 'Не удалось обработать изображение, попробуйте другой файл';
        }
    }

    if (empty($errors)) {
        // Slug при правке заголовка не пересчитывается — только если
        // его изменили в форме вручную.
        $slugBase = $input['slug'] !== '' ? $input['slug'] : (string)$page['slug'];

        updatePage($pageId, [
            'title'   => $input['title'],
            'slug'    => makeUniquePageSlug($slugBase, $pageId),
            'excerpt' => $input['excerpt'],
            'content' => $input['content'],
            'status'  => $input['status'],
        ]);

        $oldCoverId = (int)($page['cover_file_id'] ?? 0);

        if ($coverFileId > 0 || $removeCover) {
            setPageCover($pageId, $coverFileId > 0 ? $coverFileId : null);

            if ($oldCoverId > 0) {
                deleteStoredImage($oldCoverId);
            }
        }

        setFlash('success', 'Страница сохранена');
        redirectTo('admin/pages');
    }

    // Браузер не возвращает выбранный файл в форму после отправки.
    if ($hasCover && !isset($errors['cover'])) {
        $coverNotice = 'Исправьте ошибки и выберите обложку ещё раз.';
    }
}

renderTemplate('admin/pages/pages/form.tpl', [
    'page'        => $page,
    'input'       => $input,
    'errors'      => $errors,
    'cover'       => getImageVariant($page['cover_variants'], 'card'),
    'coverNotice' => $coverNotice,
]);
