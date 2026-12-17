<?php

require ROOT . 'app/models/pages.php';
require_once ROOT . 'app/services/images.php';

$page = getPageBySlug($pageSlug);
requireFound($page);

if ($page['status'] !== 'published') {
    abort404();
}

renderTemplate('pages/pages/view.tpl', [
    'page'  => $page,
    'cover' => getImageVariant($page['cover_variants'], 'full'),
]);
