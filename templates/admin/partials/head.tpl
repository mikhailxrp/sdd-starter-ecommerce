<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="<?= e($pageDescription ?? 'Управление сайтом ' . APP_NAME) ?>">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?= e($pageTitle ?? APP_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= asset('assets/favicon/favicon.svg') ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= asset('assets/favicon/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/main.css') ?>">
<?php include ROOT . 'templates/admin/components/theme-init.tpl'; ?>
