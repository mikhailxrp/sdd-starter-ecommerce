<?php

/*
Хелперы ядра. Функции, а не классы — так же, как во всём проекте.
Файл подключается один раз из index.php и доступен везде.
*/

function abort404(): never
{
    http_response_code(404);
    renderTemplate('pages/404.tpl');
    exit;
}

/*
Числовой ID из URL. Всё, что не положительное целое, — 404.
Использовать для каждого сегмента-идентификатора: /admin/blog/{id}
*/
function requireNumericId(mixed $value): int
{
    if (!is_numeric($value) || (int)$value <= 0) {
        abort404();
    }

    return (int)$value;
}

/*
Проверка, что запись из модели найдена. Пустой результат — 404.
*/
function requireFound(mixed $value): void
{
    if (empty($value)) {
        abort404();
    }
}

/*
Защита от XSS.

Функция e() — короткий alias для экранирования HTML-вывода.
Любые данные (из БД, из $_POST, из $_GET) перед выводом в шаблоне
обязаны проходить через e():

    <h1><?= e($post['title']) ?></h1>
*/
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*
Адрес сайта для ссылок в письмах. SITE_URL из config/local.php,
без него — HOST (только локально: HOST берётся из заголовка запроса).
*/
function siteUrl(): string
{
    return defined('SITE_URL') ? rtrim((string)SITE_URL, '/') . '/' : HOST;
}

/*
URL статического ресурса с cache-busting-суффиксом ?v=<mtime>.
После правки ассета браузер подхватывает новую версию.

    <script type="module" src="<?= asset('assets/js/main.js') ?>"></script>
*/
function asset(string $path): string
{
    $path     = ltrim($path, '/');
    $fullPath = ROOT . $path;
    $url      = HOST . $path;

    if (is_file($fullPath)) {
        $url .= '?v=' . filemtime($fullPath);
    }

    return $url;
}

/*
Форматирование цены. Валюту меняем под проект.
*/
function formatPrice(int $price): string
{
    return number_format($price, 0, '', ' ') . ' ' . APP_CURRENCY_SYMBOL;
}

function csrfToken(): string
{
    $token = $_SESSION['_csrf_token'] ?? null;

    if (!is_string($token) || $token === '') {
        $token = bin2hex(random_bytes(32));
        $_SESSION['_csrf_token'] = $token;
    }

    return $token;
}

/*
Скрытое поле с CSRF-токеном. Вставлять в каждую POST-форму.
*/
function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrfToken()) . '">';
}

function verifyCsrfToken(mixed $token): bool
{
    $sessionToken = $_SESSION['_csrf_token'] ?? null;

    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    if (!is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/*
Редирект по внутреннему пути. Каждое POST-действие завершается им (PRG).
*/
function redirectTo(string $path): never
{
    header('Location: ' . HOST . ltrim($path, '/'));
    exit;
}

function isPost(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function isGet(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

/*
Многострочное поле формы (<textarea>) из $_POST: trim плюс приведение
переносов строк к \n.

Браузер по требованию HTML-спецификации отправляет содержимое <textarea>
всегда в \r\n — независимо от того, Windows у посетителя, macOS или Linux.
На вывод это не влияет (nl2br() считает \r\n одним переносом), но ломает
всё, что сравнивает текст побайтово: сверку с database/seeds/, диффы,
тесты, поиск через LIKE по нескольким строкам. Лишний \r к тому же
занимает второй байт и сбивает подсчёт длины.

Поэтому переносы нормализуются на входе. \r без \n — наследство
Mac OS 9, стоит дёшево и закрывает вставку из совсем древних источников.

Там, где CRLF требует формат (заголовки HTTP, письма), он ставится
на выходе: для писем это делает PHPMailer.

Однострочные поля берутся обычным trim($_POST[...]).
*/
function postText(string $key): string
{
    $value = (string)($_POST[$key] ?? '');

    return trim(str_replace(["\r\n", "\r"], "\n", $value));
}

/*
JSON-ответ для AJAX-эндпоинтов. Завершает выполнение.
*/
function jsonResponse(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/*
Одноразовое сообщение в сессии — показать после редиректа.
*/
function setFlash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function getFlash(string $key): ?string
{
    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);

    return $message;
}

/*
Русское склонение слова по числу.
pluralRu(1, 'пост', 'поста', 'постов') → 'пост'
*/
function pluralRu(int $n, string $one, string $few, string $many): string
{
    $mod100 = abs($n) % 100;
    $mod10  = $mod100 % 10;

    if ($mod100 > 10 && $mod100 < 20) {
        return $many;
    }

    if ($mod10 === 1) {
        return $one;
    }

    if ($mod10 > 1 && $mod10 < 5) {
        return $few;
    }

    return $many;
}

/*
Начало текста для превью: переводы строк схлопываются в пробел,
текст длиннее $limit символов обрезается по границе слова и получает «…».
truncateText('Длинный текст записи…', 150)
*/
function truncateText(string $text, int $limit): string
{
    $text = trim((string)preg_replace('/\s+/u', ' ', strip_tags($text)));

    if (mb_strlen($text) <= $limit) {
        return $text;
    }

    $cut       = mb_substr($text, 0, $limit);
    $lastSpace = mb_strrpos($cut, ' ');

    if ($lastSpace !== false && $lastSpace > $limit * 0.6) {
        $cut = mb_substr($cut, 0, $lastSpace);
    }

    return rtrim($cut, " \t.,;:!?—–-") . '…';
}

/*
Вес файла для человека: «512 Б», «115 КБ», «1,2 МБ». Основание 1024 —
как у файловых менеджеров ОС. Дробная часть — только у мегабайт и выше,
и только если она не ноль: «10 МБ», а не «10,0 МБ».
*/
function formatFileSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' Б';
    }

    if ($bytes < 1024 * 1024) {
        return round($bytes / 1024) . ' КБ';
    }

    $units = ['МБ', 'ГБ', 'ТБ'];
    $value = $bytes / 1024 / 1024;
    $unit  = 0;

    while ($value >= 1024 && $unit < count($units) - 1) {
        $value /= 1024;
        $unit++;
    }

    $number = number_format($value, 1, ',', ' ');

    return (str_ends_with($number, ',0') ? substr($number, 0, -2) : $number) . ' ' . $units[$unit];
}

/*
Дата из БД (UTC, формат datetime('now')) в местном времени сервера.
formatUtcDateTime('2026-09-18 13:56:24') → '18.09.2026 16:56'
*/
function formatUtcDateTime(string $utcDateTime, string $format = 'd.m.Y H:i'): string
{
    try {
        $date = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
    } catch (Exception) {
        return $utcDateTime;
    }

    return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
}

/*
Запрос не влез в post_max_size: PHP молча отдаёт пустые $_POST и $_FILES,
а контроллер принял бы это за подделку CSRF. Проверяется до CSRF.
*/
function isPostTooLarge(): bool
{
    return isPost() && $_POST === [] && $_FILES === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

require ROOT . 'app/helpers/mail-logger.php';
