<?php

/*
Карта маршрутов: начало URL → файл контроллера (или под-роутера).

Как это работает:
1. parseRoute() разбирает URL в массив сегментов.
2. Здесь из первых сегментов собирается $routeKey.
3. $routes[$routeKey] указывает на файл, который подключается.
4. Файл получает готовый $segments и разбирается с остальными сегментами сам.

Правило: в этом файле нет бизнес-логики — только сопоставление URL и файла.
*/

$segments = parseRoute();
$module   = $segments[0] ?? '/';
$routeKey = $module;

// Разделы второго уровня объявляются здесь. Пример:
// if ($module === 'admin' && isset($segments[1])) {
//     $routeKey = 'admin/' . $segments[1];
// }

$routes = [
    '/'               => ROOT . 'app/controllers/home.php',
    'blog'            => ROOT . 'app/controllers/blog/index.php',
    'pages'           => ROOT . 'app/controllers/pages/index.php',

    // Вход и восстановление доступа.
    'login'           => ROOT . 'app/controllers/auth/login.php',
    'logout'          => ROOT . 'app/controllers/auth/logout.php',
    'forgot-password' => ROOT . 'app/controllers/auth/forgot-password.php',
    'reset-password'  => ROOT . 'app/controllers/auth/reset-password.php',

    // Админка. Защита — первой строкой её под-роутера.
    'admin'           => ROOT . 'app/controllers/admin/index.php',
];

$controller = $routes[$routeKey] ?? null;

if ($controller === null || !file_exists($controller)) {
    abort404();
}

require $controller;
