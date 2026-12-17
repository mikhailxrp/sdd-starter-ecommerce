<?php

/*
Создание записи. Эталон POST-действия:

1. $input собирается из $_POST — строки через trim(), числа через (int),
   многострочные поля через postText() (trim + переносы к \n).
2. CSRF-токен проверяется до любой записи.
3. Валидация — вызовом функции из app/validators/, не инлайном.
4. Успех → flash-сообщение → redirectTo() (PRG-паттерн, без echo).
5. Ошибки → тот же шаблон формы с $errors и $input.

Обложка необязательна. Файл обрабатывается, только когда все поля
прошли проверку, — иначе на диске оставались бы картинки без записи.
*/

require ROOT . 'app/models/posts.php';
require ROOT . 'app/validators/PostValidator.php';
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
        $slugBase = $input['slug'] !== '' ? $input['slug'] : generatePostSlug($input['title']);

        $newPostId = createPost([
            'title'   => $input['title'],
            'slug'    => makeUniquePostSlug($slugBase),
            'excerpt' => $input['excerpt'],
            'content' => $input['content'],
            'status'  => $input['status'],
        ]);

        if ($coverFileId > 0) {
            setPostCover($newPostId, $coverFileId);
        }

        setFlash('success', 'Запись создана');
        redirectTo('admin');
    }

    // Браузер не возвращает выбранный файл в форму после отправки.
    if ($hasCover && !isset($errors['cover'])) {
        $coverNotice = 'Исправьте ошибки и выберите обложку ещё раз.';
    }
}

renderTemplate('admin/pages/blog/form.tpl', [
    'post'        => null,
    'input'       => $input,
    'errors'      => $errors,
    'cover'       => null,
    'coverNotice' => $coverNotice,
]);
