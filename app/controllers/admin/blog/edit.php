<?php

/*
Редактирование записи. $postId уже проверен под-роутером
через requireNumericId().

Обложка: новый файл заменяет старую, галочка cover_remove убирает её.
Старые версии удаляются с диска только после того, как запись сохранена.
*/

require ROOT . 'app/models/posts.php';
require ROOT . 'app/validators/PostValidator.php';
require_once ROOT . 'app/validators/ImageValidator.php';
require_once ROOT . 'app/services/images.php';

$post = getPostById($postId);
requireFound($post);

$errors      = [];
$coverNotice = '';
$input       = [
    'title'   => (string)$post['title'],
    'slug'    => (string)$post['slug'],
    'excerpt' => (string)$post['excerpt'],
    'content' => (string)$post['content'],
    'status'  => (string)$post['status'],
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
    $errors      = validatePostData($input);

    if ($hasCover) {
        $coverErrors = validateImageUpload($coverUpload, 'post_cover');

        if (!empty($coverErrors)) {
            $errors['cover'] = $coverErrors['file'];
        }
    }

    $coverFileId = 0;

    if (empty($errors) && $hasCover) {
        $coverFileId = storeUploadedImage($coverUpload, 'post_cover', currentUserId());

        if ($coverFileId === 0) {
            $errors['cover'] = 'Не удалось обработать изображение, попробуйте другой файл';
        }
    }

    if (empty($errors)) {
        // Slug при правке заголовка не пересчитывается — только если
        // его изменили в форме вручную.
        $slugBase = $input['slug'] !== '' ? $input['slug'] : (string)$post['slug'];

        updatePost($postId, [
            'title'   => $input['title'],
            'slug'    => makeUniquePostSlug($slugBase, $postId),
            'excerpt' => $input['excerpt'],
            'content' => $input['content'],
            'status'  => $input['status'],
        ]);

        $oldCoverId = (int)($post['cover_file_id'] ?? 0);

        if ($coverFileId > 0 || $removeCover) {
            setPostCover($postId, $coverFileId > 0 ? $coverFileId : null);

            if ($oldCoverId > 0) {
                deleteStoredImage($oldCoverId);
            }
        }

        setFlash('success', 'Запись сохранена');
        redirectTo('admin');
    }

    // Браузер не возвращает выбранный файл в форму после отправки.
    if ($hasCover && !isset($errors['cover'])) {
        $coverNotice = 'Исправьте ошибки и выберите обложку ещё раз.';
    }
}

renderTemplate('admin/pages/blog/form.tpl', [
    'post'        => $post,
    'input'       => $input,
    'errors'      => $errors,
    'cover'       => getImageVariant($post['cover_variants'], 'card'),
    'coverNotice' => $coverNotice,
]);
