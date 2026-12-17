<?php

/*
Список опубликованных страниц — только названия и ссылки.
*/

require ROOT . 'app/models/pages.php';

renderTemplate('pages/pages/list.tpl', [
    'pages' => getPublishedPages(),
]);
