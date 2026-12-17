<?php

/*
Создание статической страницы. Порядок тот же, что у записи блога:
$input из $_POST → CSRF → валидация → обложка → запись → redirectTo().

Обложка необязательна. Файл обрабатывается, только когда все поля
прошли проверку, — иначе на диске оставались бы картинки без страницы.
*/

require ROOT . 'app/models/pages.php';
require ROOT . 'app/validators/PageValidator.php';
require_once ROOT . 'app/validators/ImageValidator.php';
require_once ROOT . 'app/services/images.php';

$errors      = [];
$coverNotice = '';
$input       = [
    'title'   => '',
    'slug'    => '',
    'excerpt' => '',
    'content' => '',
    'status'  => 'draft',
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
        $slugBase = $input['slug'] !== '' ? $input['slug'] : generatePageSlug($input['title']);

        $newPageId = createPage([
            'title'   => $input['title'],
            'slug'    => makeUniquePageSlug($slugBase),
            'excerpt' => $input['excerpt'],
            'content' => $input['content'],
            'status'  => $input['status'],
        ]);

        if ($coverFileId > 0) {
            setPageCover($newPageId, $coverFileId);
        }

        setFlash('success', 'Страница создана');
        redirectTo('admin/pages');
    }

    // Браузер не возвращает выбранный файл в форму после отправки.
    if ($hasCover && !isset($errors['cover'])) {
        $coverNotice = 'Исправьте ошибки и выберите обложку ещё раз.';
    }
}

renderTemplate('admin/pages/pages/form.tpl', [
    'page'        => null,
    'input'       => $input,
    'errors'      => $errors,
    'cover'       => null,
    'coverNotice' => $coverNotice,
]);
