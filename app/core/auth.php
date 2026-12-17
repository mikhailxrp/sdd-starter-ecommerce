<?php

/*
Авторизация на уровне сессии. Здесь нет SQL и нет проверки пароля —
только «кто вошёл» и защита роутов. Проверка пароля и блокировка
перебора — в app/services/login.php.

Защита роута вызывается первой строкой контроллера или под-роутера:

    requireAdmin();
*/

function loginUser(array $user): void
{
    // Новый ID сессии при входе — защита от фиксации сессии.
    session_regenerate_id(true);

    $_SESSION['auth'] = [
        'user_id' => (int)$user['id'],
        'email'   => (string)$user['email'],
        'role'    => (string)$user['role'],
    ];
}

function logoutUser(): void
{
    unset($_SESSION['auth']);
    session_regenerate_id(true);
}

function isLoggedIn(): bool
{
    return isset($_SESSION['auth']['user_id']);
}

function isAdmin(): bool
{
    return isLoggedIn() && ($_SESSION['auth']['role'] ?? '') === 'admin';
}

function currentUserId(): int
{
    return (int)($_SESSION['auth']['user_id'] ?? 0);
}

function currentUserEmail(): string
{
    return (string)($_SESSION['auth']['email'] ?? '');
}

/*
После смены email адрес в сессии обновляется — иначе шапка
и currentUserEmail() показывали бы прежний до следующего входа.
*/
function setCurrentUserEmail(string $email): void
{
    if (isLoggedIn()) {
        $_SESSION['auth']['email'] = $email;
    }
}

/*
Гость уходит на /login. Адрес, куда он шёл, запоминается,
и после входа его возвращают туда же.
*/
function requireAuth(): void
{
    if (isLoggedIn()) {
        return;
    }

    $requestPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $_SESSION['auth_return_to'] = ltrim($requestPath, '/');

    redirectTo('login');
}

function requireAdmin(): void
{
    requireAuth();

    if (!isAdmin()) {
        abort404();
    }
}

/*
Куда вести после входа. Берётся только внутренний путь, сохранённый
requireAuth(): внешний адрес сюда попасть не может, redirectTo()
всё равно подставляет HOST спереди.
*/
function pullAuthReturnPath(string $default): string
{
    $path = (string)($_SESSION['auth_return_to'] ?? '');
    unset($_SESSION['auth_return_to']);

    if ($path === '' || !preg_match('#^[a-z0-9/_-]+$#i', $path)) {
        return $default;
    }

    return $path;
}
