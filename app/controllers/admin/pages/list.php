<?php

require ROOT . 'app/models/pages.php';

renderTemplate('admin/pages/pages/list.tpl', [
    'pages'   => getAllPages(),
    'success' => getFlash('success'),
]);
