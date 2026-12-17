<?php

/*
Выход. Только POST с CSRF — иначе выйти «за» админа можно было бы
картинкой с чужого сайта.
*/

if (!isPost() || !verifyCsrfToken($_POST['_csrf'] ?? '')) {
    abort404();
}

logoutUser();

setFlash('success', 'Вы вышли из админки');
redirectTo('login');
