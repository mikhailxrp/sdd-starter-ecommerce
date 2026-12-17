<?php

/*
Проверка сервера: подходит ли хостинг под стек проекта.
Порядок выкладки и описание проверок — .docs/app/deployment.md.

Запуск:
  в браузере — /server-check.php?key=КЛЮЧ, ключ — константа SERVER_CHECK_KEY
               в config/local.php (без ключа страница подскажет, что делать);
  в консоли  — php server-check.php [--url=https://example.com/]
               ключ не нужен; --url добавляет HTTP-проверки .htaccess.

Файл автономный: не подключает index.php, vendor/ и config/app.php, чтобы
отчёт выводился даже там, где само приложение упадёт на старте.

Синтаксис намеренно старый — array(), без ??, типов, стрелочных функций
и match. На PHP 5/7 скрипт должен запуститься и сказать «обновите PHP»,
а не упасть с Parse error. Не «осовременивать».

Требования к PHP и расширениям берутся из composer.json и composer.lock —
это единственный источник. Новое расширение → строка "ext-…" в composer.json.
*/

define('SC_ROOT', dirname(__FILE__) . '/');
define('SC_IS_CLI', PHP_SAPI === 'cli');
define('SC_KEY_MIN_LENGTH', 16);
define('SC_HTTP_TIMEOUT', 5);

// Папки, куда приложение пишет: база, логи, письма, загрузки.
function sc_writable_dirs()
{
    return array('database', 'storage/logs', 'storage/cache', 'storage/temp', 'storage/mail-log', 'storage/backups', 'uploads');
}

// Функции, без которых приложение не работает, — проверяются по disable_functions.
function sc_critical_functions()
{
    return array(
        'ini_set'                     => 'настройки сессии',
        'session_start'               => 'вход в админку',
        'session_regenerate_id'       => 'вход в админку',
        'set_error_handler'           => 'журнал ошибок',
        'register_shutdown_function'  => 'журнал фатальных ошибок',
        'file_put_contents'           => 'логи и копии писем',
        'mkdir'                       => 'папки логов',
        'random_bytes'                => 'CSRF-токены и ссылки сброса пароля',
        'password_hash'               => 'пароли',
        'password_verify'             => 'пароли',
        'hash_equals'                 => 'проверка CSRF',
        'header'                      => 'редиректы',
        'stream_socket_client'        => 'SMTP (PHPMailer)',
        'stream_socket_enable_crypto' => 'TLS для SMTP',
    );
}

/*
Рекомендуемые расширения: без них проект работает, но хуже.
Источник — раздел "suggest" в composer.json: "ext-имя": "зачем проекту".
Тот же список показывает страница /admin/system.
*/
function sc_recommended_extensions()
{
    $extensions = array();
    $jsonText = @file_get_contents(SC_ROOT . 'composer.json');

    if (!is_string($jsonText) || $jsonText === '' || !function_exists('json_decode')) {
        return $extensions;
    }

    $composer = json_decode($jsonText, true);
    $suggest = isset($composer['suggest']) && is_array($composer['suggest']) ? $composer['suggest'] : array();

    foreach ($suggest as $name => $purpose) {
        if (strpos($name, 'ext-') === 0) {
            $extensions[strtolower(substr($name, 4))] = (string)$purpose;
        }
    }

    return $extensions;
}

if (is_file(SC_ROOT . 'config/local.php')) {
    include SC_ROOT . 'config/local.php';
}

if (!SC_IS_CLI) {
    sc_guard_web_access();
}

$scOptions = SC_IS_CLI ? sc_cli_options() : array();
$scEnv = sc_detect_environment($scOptions);
$scResults = array();

sc_check_php($scResults, $scEnv);
sc_check_php_settings($scResults, $scEnv);
sc_check_sqlite($scResults, $scEnv);
sc_check_files($scResults, $scEnv);
sc_check_web_server($scResults, $scEnv);
sc_check_mail($scResults, $scEnv);

if (SC_IS_CLI) {
    exit(sc_render_cli($scResults, $scEnv));
}

sc_render_html($scResults, $scEnv);

// ─── Доступ по ключу ─────────────────────────────────────────────────────

/*
В браузере отчёт открывается только с ?key= из config/local.php:
он раскрывает версии, пути и настройки сервера. Без ключа — 403 и подсказка,
где ключ записан; сам ключ на странице не показывается.
*/
function sc_guard_web_access()
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('Content-Type: text/html; charset=utf-8');

    $configured = defined('SERVER_CHECK_KEY') ? (string)SERVER_CHECK_KEY : '';
    $given = isset($_GET['key']) ? (string)$_GET['key'] : '';

    if (strlen($configured) >= SC_KEY_MIN_LENGTH && $given !== '' && sc_equals($configured, $given)) {
        return;
    }

    if ($given !== '') {
        usleep(500000);
    }

    sc_status_code(403);

    $url = sc_self_url();
    $hasLocal = is_file(SC_ROOT . 'config/local.php');
    $newKey = sc_random_key();

    $body = '<h1>Проверка сервера закрыта ключом</h1>';

    if ($configured === '') {
        $body .= '<p>Ключ доступа ещё не задан. Отчёт показывает версии, пути и настройки сервера, '
            . 'поэтому без ключа он не открывается.</p><ol>';

        if ($hasLocal) {
            $body .= '<li>Откройте файл <code>config/local.php</code> на сервере '
                . '(файловый менеджер панели хостинга, FTP или SSH).</li>';
        } else {
            $body .= '<li>Файла <code>config/local.php</code> нет. Создайте его из шаблона: '
                . 'скопируйте <code>config/local.example.php</code> в <code>config/local.php</code> '
                . '(по SSH: <code>cp config/local.example.php config/local.php</code>).</li>';
        }

        $body .= '<li>Допишите в конец строку — ключ сгенерирован случайно, можно взять этот:'
            . '<pre>define(\'SERVER_CHECK_KEY\', \'' . sc_e($newKey) . '\');</pre></li>'
            . '<li>Откройте <a href="' . sc_e($url . '?key=' . $newKey) . '">' . sc_e($url) . '?key=' . sc_e($newKey) . '</a></li></ol>';
    } elseif (strlen($configured) < SC_KEY_MIN_LENGTH) {
        $body .= '<p>Ключ в <code>config/local.php</code> слишком короткий — нужно не меньше '
            . SC_KEY_MIN_LENGTH . ' символов. Замените строку на:'
            . '<pre>define(\'SERVER_CHECK_KEY\', \'' . sc_e($newKey) . '\');</pre>'
            . 'и откройте <code>' . sc_e($url) . '?key=' . sc_e($newKey) . '</code></p>';
    } else {
        $body .= ($given !== ''
                ? '<p><strong>Ключ не подошёл.</strong></p>'
                : '<p>Добавьте ключ к адресу: <code>' . sc_e($url) . '?key=ВАШ_КЛЮЧ</code></p>')
            . '<p>Ключ записан в файле <code>config/local.php</code> на сервере, в константе '
            . '<code>SERVER_CHECK_KEY</code>. Посмотреть его можно:</p><ul>'
            . '<li>в файловом менеджере панели хостинга или по FTP — открыть <code>config/local.php</code>;</li>'
            . '<li>по SSH: <code>grep SERVER_CHECK_KEY config/local.php</code></li></ul>';
    }

    $body .= '<p class="note">Из консоли ключ не нужен: <code>php server-check.php</code></p>';

    echo sc_html_page('Проверка сервера', $body);
    exit;
}

function sc_equals($known, $given)
{
    if (function_exists('hash_equals')) {
        return hash_equals($known, $given);
    }

    return $known === $given;
}

function sc_random_key()
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes(16));
    }

    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes(16));
    }

    return md5(uniqid(mt_rand(), true));
}

function sc_status_code($code)
{
    if (function_exists('http_response_code')) {
        http_response_code($code);
        return;
    }

    header('HTTP/1.1 ' . $code);
}

function sc_self_url()
{
    $scheme = sc_request_is_https() ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $path = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/server-check.php';

    return $scheme . '://' . $host . $path;
}

// ─── Окружение ───────────────────────────────────────────────────────────

function sc_cli_options()
{
    $options = array('url' => '', 'color' => true);

    foreach (array_slice($GLOBALS['argv'], 1) as $arg) {
        if (strpos($arg, '--url=') === 0) {
            $options['url'] = substr($arg, 6);
        } elseif ($arg === '--no-color') {
            $options['color'] = false;
        } elseif ($arg === '--help' || $arg === '-h') {
            echo "Проверка сервера под стек проекта.\n\n"
                . "  php server-check.php                    проверить PHP, расширения, права, SQLite, SMTP\n"
                . "  php server-check.php --url=https://site/ ещё и HTTP-проверки .htaccess на этом адресе\n"
                . "  --no-color                              без цвета\n\n"
                . "Код выхода: 0 — ошибок нет, 1 — есть ошибки.\n";
            exit(0);
        }
    }

    if (function_exists('stream_isatty')) {
        $options['color'] = $options['color'] && stream_isatty(STDOUT);
    } elseif (function_exists('posix_isatty')) {
        $options['color'] = $options['color'] && posix_isatty(STDOUT);
    }

    return $options;
}

function sc_detect_environment($options)
{
    $phpShort = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

    $env = array(
        'options'  => $options,
        'php'      => $phpShort,
        // Версия для имён пакетов: на слишком старом PHP советуем ставить 8.3.
        'pkg'      => version_compare(PHP_VERSION, '8.0.0', '>=') ? $phpShort : '8.3',
        'sapi'     => PHP_SAPI,
        'os'       => sc_detect_os(),
        'docker'   => @is_file('/.dockerenv'),
        'user'     => sc_process_user(),
        'software' => isset($_SERVER['SERVER_SOFTWARE']) ? (string)$_SERVER['SERVER_SOFTWARE'] : '',
        'htaccess' => @is_file(SC_ROOT . '.htaccess') ? (string)@file_get_contents(SC_ROOT . '.htaccess') : '',
    );

    $software = strtolower($env['software']);

    if (SC_IS_CLI) {
        $env['server'] = 'cli';
    } elseif (strpos($software, 'nginx') !== false) {
        $env['server'] = 'nginx';
    } elseif (strpos($software, 'litespeed') !== false) {
        $env['server'] = 'litespeed';
    } elseif (strpos($software, 'apache') !== false) {
        $env['server'] = 'apache';
    } else {
        $env['server'] = 'other';
    }

    return $env;
}

function sc_detect_os()
{
    if (DIRECTORY_SEPARATOR === '\\') {
        return 'windows';
    }

    $release = @file_get_contents('/etc/os-release');

    if (!is_string($release) || $release === '') {
        return 'other';
    }

    $ids = '';

    if (preg_match_all('/^(ID|ID_LIKE)=("?)([^"\n]*)\2$/m', $release, $matches)) {
        $ids = ' ' . strtolower(implode(' ', $matches[3])) . ' ';
    }

    if (preg_match('/ (debian|ubuntu) /', $ids)) {
        return 'debian';
    }

    if (preg_match('/ (rhel|centos|fedora|almalinux|rocky) /', $ids)) {
        return 'rhel';
    }

    if (strpos($ids, ' alpine ') !== false) {
        return 'alpine';
    }

    return 'other';
}

function sc_process_user()
{
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $info = @posix_getpwuid(posix_geteuid());

        if (is_array($info) && isset($info['name'])) {
            return $info['name'];
        }
    }

    return '';
}

// ─── Требования из composer ──────────────────────────────────────────────

function sc_requirements()
{
    $requirements = array('php' => '', 'ext' => array(), 'error' => '');
    $jsonText = @file_get_contents(SC_ROOT . 'composer.json');

    if (!is_string($jsonText) || $jsonText === '') {
        $requirements['error'] = 'composer.json не найден — нечем сверять требования';
        return $requirements;
    }

    // Без ext-json (бывает на PHP 7) читаем composer.json регуляркой.
    if (!function_exists('json_decode')) {
        if (preg_match('/"php"\s*:\s*"([^"]+)"/', $jsonText, $match)) {
            $requirements['php'] = $match[1];
        }

        if (preg_match_all('/"ext-([A-Za-z0-9_\-]+)"\s*:/', $jsonText, $matches)) {
            foreach ($matches[1] as $name) {
                $requirements['ext'][strtolower($name)] = 'composer.json';
            }
        }

        return $requirements;
    }

    $composer = json_decode($jsonText, true);
    $require = isset($composer['require']) && is_array($composer['require']) ? $composer['require'] : array();

    foreach ($require as $name => $constraint) {
        if ($name === 'php') {
            $requirements['php'] = (string)$constraint;
        } elseif (strpos($name, 'ext-') === 0) {
            $requirements['ext'][strtolower(substr($name, 4))] = 'composer.json';
        }
    }

    // Расширения, которые требуют сами пакеты (PHPMailer и т. п.).
    $lock = json_decode((string)@file_get_contents(SC_ROOT . 'composer.lock'), true);
    $packages = isset($lock['packages']) && is_array($lock['packages']) ? $lock['packages'] : array();

    foreach ($packages as $package) {
        if (empty($package['require']) || !is_array($package['require'])) {
            continue;
        }

        foreach ($package['require'] as $name => $constraint) {
            $ext = strtolower(substr($name, 4));

            if (strpos($name, 'ext-') === 0 && !isset($requirements['ext'][$ext])) {
                $requirements['ext'][$ext] = $package['name'];
            }
        }
    }

    return $requirements;
}

// Нижняя граница из ограничения composer: ">=8.0", "^8.1", "~8.2" → 8.0 / 8.1 / 8.2.
function sc_min_version($constraint)
{
    $min = '';

    if (preg_match_all('/(\d+)(?:\.(\d+))?(?:\.(\d+))?/', $constraint, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $version = $match[1] . '.' . (isset($match[2]) && $match[2] !== '' ? $match[2] : '0')
                . '.' . (isset($match[3]) && $match[3] !== '' ? $match[3] : '0');

            if ($min === '' || version_compare($version, $min, '<')) {
                $min = $version;
            }
        }
    }

    return $min;
}

function sc_extension_loaded($name)
{
    if ($name === 'zend-opcache' || $name === 'zend opcache' || $name === 'opcache') {
        return extension_loaded('Zend OPcache');
    }

    return extension_loaded($name);
}

// ─── Проверки: PHP и расширения ──────────────────────────────────────────

function sc_check_php(&$results, $env)
{
    $group = 'PHP и расширения';
    $requirements = sc_requirements();

    if ($requirements['error'] !== '') {
        sc_add($results, $group, 'Требования проекта', 'warn', $requirements['error'], array(
            sc_fix('Проверьте, что composer.json загружен на сервер вместе с проектом.'),
        ));
    }

    $min = sc_min_version($requirements['php']);

    if ($min !== '') {
        $shortMin = preg_replace('/\.0$/', '', $min);

        if (version_compare(PHP_VERSION, $min, '>=')) {
            sc_add($results, $group, 'Версия PHP', 'ok', PHP_VERSION . ' — нужна ' . $shortMin . ' или новее');
        } else {
            sc_add($results, $group, 'Версия PHP', 'fail', PHP_VERSION . ' — нужна ' . $shortMin . ' или новее', sc_php_version_fixes($env));
        }
    }

    sc_add($results, $group, 'Режим работы PHP', 'info', sc_sapi_label($env['sapi']));

    $iniFile = function_exists('php_ini_loaded_file') ? php_ini_loaded_file() : false;
    sc_add($results, $group, 'Файл php.ini', 'info', $iniFile ? $iniFile : 'не загружен — действуют значения по умолчанию');

    $loaded = array();
    $missing = array();

    foreach ($requirements['ext'] as $ext => $source) {
        if (sc_extension_loaded($ext)) {
            $loaded[] = $ext;
        } else {
            $missing[] = $ext . ($source === 'composer.json' ? '' : ' (нужно пакету ' . $source . ')');
        }
    }

    if (count($requirements['ext']) > 0) {
        if (count($missing) === 0) {
            sc_add($results, $group, 'Обязательные расширения', 'ok', implode(', ', $loaded));
        } else {
            sc_add($results, $group, 'Обязательные расширения', 'fail', 'нет: ' . implode(', ', $missing),
                sc_extension_fixes(array_keys(array_diff_key($requirements['ext'], array_flip($loaded))), $env));
        }
    }

    $recommendedMissing = array();

    foreach (sc_recommended_extensions() as $ext => $purpose) {
        if (!isset($requirements['ext'][$ext]) && !sc_extension_loaded($ext)) {
            $recommendedMissing[$ext] = $ext . ' — ' . $purpose;
        }
    }

    if (count($recommendedMissing) === 0) {
        sc_add($results, $group, 'Рекомендуемые расширения', 'ok', implode(', ', array_keys(sc_recommended_extensions())));
    } else {
        sc_add($results, $group, 'Рекомендуемые расширения', 'warn', 'нет: ' . implode('; ', $recommendedMissing),
            sc_extension_fixes(array_keys($recommendedMissing), $env));
    }

    if (extension_loaded('gd') && function_exists('gd_info')) {
        $gd = gd_info();
        $formats = array(
            'JPEG' => !empty($gd['JPEG Support']) || !empty($gd['JPG Support']),
            'PNG'  => !empty($gd['PNG Support']),
            // Все версии загруженных изображений сохраняются в WebP (config/images.php).
            'WebP' => !empty($gd['WebP Support']),
        );
        $gdMissing = array_keys(array_filter($formats, 'sc_is_false'));

        if (count($gdMissing) === 0) {
            sc_add($results, $group, 'GD: форматы JPEG, PNG и WebP', 'ok', isset($gd['GD Version']) ? 'GD ' . $gd['GD Version'] : '');
        } else {
            $fixes = array(
                sc_fix('GD собран без поддержки ' . implode(', ', $gdMissing) . ' — загрузка изображений не заработает: версии сохраняются в WebP, исходники бывают JPEG, PNG и WebP.', '', 'Хостинг с панелью'),
                sc_fix('Попросите поддержку включить GD с поддержкой ' . implode(', ', $gdMissing) . '.'),
            );

            if ($env['docker']) {
                $fixes[] = sc_fix('В Dockerfile пересоберите GD с форматами:',
                    "RUN apt-get install -y libjpeg-dev libpng-dev libwebp-dev \\\n && docker-php-ext-configure gd --with-jpeg --with-webp \\\n && docker-php-ext-install gd", 'Docker');
            } else {
                $fixes[] = sc_fix('Пакет GD из репозитория дистрибутива собран с JPEG, PNG и WebP — поставьте его вместо самосборного:',
                    sc_install_command(array('gd'), $env), 'VPS');
            }

            sc_add($results, $group, 'GD: форматы JPEG, PNG и WebP', 'fail', 'нет: ' . implode(', ', $gdMissing), $fixes);
        }
    }
}

function sc_is_false($value)
{
    return !$value;
}

function sc_sapi_label($sapi)
{
    $labels = array(
        'apache2handler' => 'модуль Apache (mod_php) — php_value в .htaccess действуют',
        'fpm-fcgi'       => 'PHP-FPM — настройки PHP задаются в .user.ini, php_value в .htaccess не действуют',
        'cgi-fcgi'       => 'CGI/FastCGI — настройки PHP задаются в .user.ini, php_value в .htaccess не действуют',
        'litespeed'      => 'LiteSpeed — php_value в .htaccess действуют',
        'cli'            => 'консоль (CLI) — у консольного PHP может быть свой php.ini и свой набор расширений',
        'cli-server'     => 'встроенный сервер php -S — только для локальной разработки',
    );

    return isset($labels[$sapi]) ? $labels[$sapi] : $sapi;
}

function sc_php_version_fixes($env)
{
    $fixes = array(
        sc_fix('В панели хостинга выберите для сайта PHP 8.x (пункт «Версия PHP», «Настройки PHP» или «Select PHP Version»). '
            . 'Если выбрать нельзя — хостинг не подходит, попросите поддержку перевести сайт на PHP 8.', '', 'Хостинг с панелью'),
    );

    if ($env['os'] === 'debian') {
        $fixes[] = sc_fix('Поставьте PHP ' . $env['pkg'] . '. На старых Debian/Ubuntu свежего PHP нет в репозитории — '
            . 'подключите packages.sury.org (Debian) или ppa:ondrej/php (Ubuntu).',
            'sudo apt install php' . $env['pkg'] . ' php' . $env['pkg'] . '-fpm', 'VPS');
    } elseif ($env['os'] === 'rhel') {
        $fixes[] = sc_fix('Поставьте PHP 8 из модуля или репозитория Remi:', 'sudo dnf module switch-to php:8.2', 'VPS');
    } else {
        $fixes[] = sc_fix('Установите PHP 8.x пакетным менеджером системы и переключите на него веб-сервер.', '', 'VPS');
    }

    return $fixes;
}

// ─── Команды установки ───────────────────────────────────────────────────

function sc_package_name($ext, $env)
{
    $ext = strtolower($ext);
    $v = $env['pkg'];

    if ($env['os'] === 'alpine') {
        return 'php' . str_replace('.', '', $v) . '-' . ($ext === 'zend opcache' ? 'opcache' : $ext);
    }

    $debian = array(
        'pdo_sqlite' => 'sqlite3', 'sqlite3' => 'sqlite3', 'gd' => 'gd', 'mbstring' => 'mbstring',
        'curl' => 'curl', 'intl' => 'intl', 'zip' => 'zip', 'bcmath' => 'bcmath', 'soap' => 'soap',
        'xml' => 'xml', 'dom' => 'xml', 'simplexml' => 'xml', 'xmlreader' => 'xml', 'xmlwriter' => 'xml',
        'zend opcache' => 'opcache', 'zend-opcache' => 'opcache', 'opcache' => 'opcache',
    );
    $rhel = array(
        'pdo' => 'pdo', 'pdo_sqlite' => 'pdo', 'sqlite3' => 'pdo', 'gd' => 'gd', 'mbstring' => 'mbstring',
        'intl' => 'intl', 'bcmath' => 'bcmath', 'soap' => 'soap',
        'xml' => 'xml', 'dom' => 'xml', 'simplexml' => 'xml', 'xmlreader' => 'xml', 'xmlwriter' => 'xml',
        'zend opcache' => 'opcache', 'zend-opcache' => 'opcache', 'opcache' => 'opcache',
    );

    if ($env['os'] === 'rhel') {
        return 'php-' . (isset($rhel[$ext]) ? $rhel[$ext] : 'common');
    }

    // Остальное (pdo, openssl, session, filter, fileinfo, exif, ctype…) входит в php-common.
    return 'php' . $v . '-' . (isset($debian[$ext]) ? $debian[$ext] : 'common');
}

function sc_install_command($extensions, $env)
{
    $packages = array();

    foreach ($extensions as $ext) {
        $packages[sc_package_name($ext, $env)] = true;
    }

    $list = implode(' ', array_keys($packages));

    if ($env['os'] === 'debian') {
        return 'sudo apt install ' . $list . "\n" . sc_reload_command($env);
    }

    if ($env['os'] === 'rhel') {
        return 'sudo dnf install ' . $list . "\n" . sc_reload_command($env);
    }

    if ($env['os'] === 'alpine') {
        return 'apk add ' . $list;
    }

    return '';
}

function sc_reload_command($env)
{
    $v = $env['pkg'];

    if ($env['sapi'] === 'apache2handler') {
        return $env['os'] === 'rhel' ? 'sudo systemctl reload httpd' : 'sudo systemctl reload apache2';
    }

    if ($env['sapi'] === 'fpm-fcgi') {
        return $env['os'] === 'rhel' ? 'sudo systemctl reload php-fpm' : 'sudo systemctl reload php' . $v . '-fpm';
    }

    return $env['os'] === 'rhel'
        ? 'sudo systemctl reload php-fpm   # или httpd, если PHP — модуль Apache'
        : 'sudo systemctl reload php' . $v . '-fpm   # или apache2, если PHP — модуль Apache';
}

function sc_extension_fixes($extensions, $env)
{
    $names = implode(', ', $extensions);

    $fixes = array(
        sc_fix('В панели хостинга откройте «Настройки PHP» / «Select PHP Version» / «Расширения PHP» и включите: ' . $names
            . '. Если такого пункта нет — напишите в поддержку: «Прошу включить расширения PHP ' . $names . ' для сайта».', '', 'Хостинг с панелью'),
    );

    if ($env['docker']) {
        $fixes[] = sc_fix('Сайт работает в Docker. Допишите в Dockerfile образа и пересоберите его (некоторым расширениям нужны -dev библиотеки через apt-get):',
            'RUN docker-php-ext-install ' . implode(' ', str_replace(array('zend opcache', 'zend-opcache'), 'opcache', $extensions)), 'Docker');
    } else {
        $command = sc_install_command($extensions, $env);
        $fixes[] = $command !== ''
            ? sc_fix('Установите пакеты и перезапустите PHP:', $command, 'VPS')
            : sc_fix('Установите расширения ' . $names . ' пакетным менеджером системы и перезапустите PHP.', '', 'VPS');
    }

    return $fixes;
}

// ─── Проверки: настройки PHP ─────────────────────────────────────────────

function sc_check_php_settings(&$results, $env)
{
    $group = 'Настройки PHP';

    if (!sc_ini_flag(ini_get('file_uploads'))) {
        sc_add($results, $group, 'Загрузка файлов', 'fail', 'file_uploads = Off — формы с файлами не заработают',
            sc_ini_fixes(array('file_uploads = On'), $env));
    } else {
        sc_add($results, $group, 'Загрузка файлов', 'ok', 'file_uploads = On');
    }

    // Значения, которые проект задаёт в .htaccess, — должны реально действовать.
    $expected = sc_htaccess_php_settings($env['htaccess']);

    if (count($expected) > 0) {
        if (SC_IS_CLI) {
            sc_add($results, $group, 'Настройки из .htaccess', 'skip', 'в консоли .htaccess не действует — проверьте из браузера');
        } else {
            $applied = array();
            $mismatched = array();

            foreach ($expected as $name => $value) {
                $actual = (string)ini_get($name);

                if (sc_ini_satisfies($name, $actual, $value)) {
                    $applied[] = $name . ' = ' . $value;
                } else {
                    $mismatched[] = $name . ': нужно ' . $value . ', действует ' . ($actual === '' ? 'Off' : $actual);
                }
            }

            if (count($mismatched) === 0) {
                sc_add($results, $group, 'Настройки из .htaccess', 'ok', implode('; ', $applied));
            } else {
                $lines = array();

                foreach ($expected as $name => $value) {
                    $lines[] = $name . ' = ' . $value;
                }

                sc_add($results, $group, 'Настройки из .htaccess', 'warn',
                    'не применились — ' . implode('; ', $mismatched), sc_ini_fixes($lines, $env));
            }
        }
    }

    $upload = sc_ini_bytes(ini_get('upload_max_filesize'));
    $post = sc_ini_bytes(ini_get('post_max_size'));

    if ($post > 0 && $upload > $post) {
        sc_add($results, $group, 'Размер загрузки', 'warn',
            'post_max_size (' . ini_get('post_max_size') . ') меньше upload_max_filesize (' . ini_get('upload_max_filesize') . ') — большие файлы будут теряться',
            sc_ini_fixes(array('post_max_size = ' . ini_get('upload_max_filesize')), $env));
    } else {
        sc_add($results, $group, 'Размер загрузки', 'ok',
            'upload_max_filesize = ' . ini_get('upload_max_filesize') . ', post_max_size = ' . ini_get('post_max_size'));
    }

    $memory = sc_ini_bytes(ini_get('memory_limit'));

    if ($memory !== -1 && $memory < 128 * 1024 * 1024) {
        sc_add($results, $group, 'Лимит памяти', 'warn',
            'memory_limit = ' . ini_get('memory_limit') . ' — GD может не хватить на больших фото, нужно от 128M',
            sc_ini_fixes(array('memory_limit = 128M'), $env));
    } else {
        sc_add($results, $group, 'Лимит памяти', 'ok', 'memory_limit = ' . ini_get('memory_limit'));
    }

    if (!SC_IS_CLI && !isset($expected['display_errors'])) {
        if (sc_ini_flag(ini_get('display_errors'))) {
            sc_add($results, $group, 'Вывод ошибок на экран', 'warn', 'display_errors = On — посетители увидят пути и куски кода при ошибке',
                sc_ini_fixes(array('display_errors = Off'), $env));
        } else {
            sc_add($results, $group, 'Вывод ошибок на экран', 'ok', 'display_errors = Off');
        }
    }

    $disabled = array_filter(array_map('trim', explode(',', strtolower((string)ini_get('disable_functions')))));
    $blocked = array();

    foreach (sc_critical_functions() as $function => $purpose) {
        // Только явно запрещённые: функции, которых нет из-за старой версии PHP, уже покрыты проверкой версии.
        if (in_array($function, $disabled, true)) {
            $blocked[] = $function . ' (' . $purpose . ')';
        }
    }

    if (count($blocked) === 0) {
        sc_add($results, $group, 'Запрещённые функции', 'ok', 'нужные проекту функции доступны');
    } else {
        sc_add($results, $group, 'Запрещённые функции', 'fail', 'недоступны: ' . implode(', ', $blocked), array(
            sc_fix('Напишите в поддержку: «Прошу убрать из disable_functions функции …» и перечислите их.', '', 'Хостинг с панелью'),
            sc_fix('Уберите эти функции из директивы disable_functions в php.ini'
                . (function_exists('php_ini_loaded_file') && php_ini_loaded_file() ? ' (' . php_ini_loaded_file() . ')' : '')
                . ' и перезапустите PHP.', sc_reload_command($env), 'VPS'),
        ));
    }

    $savePath = sc_session_save_path();

    if ($savePath !== '') {
        if (@is_dir($savePath) && @is_writable($savePath)) {
            sc_add($results, $group, 'Папка сессий', 'ok', $savePath);
        } else {
            sc_add($results, $group, 'Папка сессий', 'fail', $savePath . ' — нет записи, вход в админку не заработает', array(
                sc_fix('Попросите поддержку починить session.save_path или укажите свою папку. '
                    . 'Создайте storage/sessions/ и допишите в .user.ini (или php.ini):',
                    'session.save_path = "' . SC_ROOT . 'storage/sessions"'),
            ));
        }
    }

    $baseDir = (string)ini_get('open_basedir');

    if ($baseDir !== '') {
        sc_add($results, $group, 'open_basedir', 'info', 'PHP ограничен папками: ' . $baseDir);
    }
}

function sc_session_save_path()
{
    if (!function_exists('session_save_path') || ini_get('session.save_handler') !== 'files') {
        return '';
    }

    $path = (string)session_save_path();

    // Формат "N;MODE;/path" — путь последним.
    if (strpos($path, ';') !== false) {
        $parts = explode(';', $path);
        $path = end($parts);
    }

    return $path !== '' ? $path : sys_get_temp_dir();
}

function sc_htaccess_php_settings($htaccess)
{
    $settings = array();

    if (preg_match_all('/^[ \t]*php_(?:value|flag)[ \t]+(\S+)[ \t]+(.+?)[ \t]*$/mi', $htaccess, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $settings[$match[1]] = trim($match[2], '"\'');
        }
    }

    return $settings;
}

function sc_ini_flag($value)
{
    return in_array(strtolower((string)$value), array('1', 'on', 'yes', 'true'), true);
}

function sc_ini_bytes($value)
{
    $value = trim((string)$value);

    if ($value === '' || $value === '-1') {
        return $value === '-1' ? -1 : 0;
    }

    $number = (float)$value;
    $unit = strtolower(substr($value, -1));
    $multipliers = array('k' => 1024, 'm' => 1048576, 'g' => 1073741824);

    return (int)(isset($multipliers[$unit]) ? $number * $multipliers[$unit] : $number);
}

function sc_ini_satisfies($name, $actual, $expected)
{
    if (in_array(strtolower($expected), array('on', 'off', 'true', 'false', 'yes', 'no'), true)) {
        return sc_ini_flag($actual) === sc_ini_flag($expected);
    }

    if (preg_match('/^-?\d+[kmg]?$/i', $expected)) {
        $actualBytes = sc_ini_bytes($actual);
        return $actualBytes === -1 || $actualBytes >= sc_ini_bytes($expected);
    }

    return $actual === $expected;
}

function sc_ini_fixes($lines, $env)
{
    $block = implode("\n", $lines);

    $fixes = array(
        sc_fix('В панели хостинга выставьте эти значения в «Настройки PHP» или создайте в корне сайта файл .user.ini:', $block, 'Хостинг с панелью'),
    );

    if ($env['sapi'] === 'apache2handler' || $env['sapi'] === 'litespeed') {
        $fixes[] = sc_fix('PHP работает модулем веб-сервера — проверьте, что строки php_value/php_flag в .htaccess не закомментированы '
            . 'и что в настройках Apache для сайта стоит AllowOverride All.', '', 'VPS');
    } else {
        $fixes[] = sc_fix('PHP работает через FPM/CGI — php_value из .htaccess он не читает. Нужные значения лежат в .user.ini '
            . 'в корне проекта (PHP перечитывает его раз в 5 минут) или задаются в php.ini пула FPM:', $block, 'VPS');
    }

    return $fixes;
}

// ─── Проверки: SQLite ────────────────────────────────────────────────────

function sc_check_sqlite(&$results, $env)
{
    $group = 'База данных SQLite';

    if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        sc_add($results, $group, 'Драйвер PDO SQLite', 'fail', 'не установлен — см. «Обязательные расширения»');
        return;
    }

    try {
        $memory = new PDO('sqlite::memory:');
        $version = (string)$memory->query('SELECT sqlite_version()')->fetchColumn();
        $memory = null;
    } catch (Exception $e) {
        $version = '';
    }

    // Проект включает WAL (app/core/db.php) — он есть с 3.7.0.
    if ($version !== '' && version_compare($version, '3.7.0', '<')) {
        sc_add($results, $group, 'Версия SQLite', 'fail', $version . ' — нужна 3.7 или новее', sc_extension_fixes(array('pdo_sqlite'), $env));
    } else {
        sc_add($results, $group, 'Версия SQLite', 'ok', $version);
    }

    $dir = SC_ROOT . 'database';
    $probe = $dir . '/.server-check-' . substr(sc_random_key(), 0, 8) . '.sqlite';

    try {
        $pdo = new PDO('sqlite:' . $probe);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $mode = strtolower((string)$pdo->query('PRAGMA journal_mode = WAL')->fetchColumn());
        $pdo->exec('CREATE TABLE probe (id INTEGER PRIMARY KEY, value TEXT)');
        $pdo->exec("INSERT INTO probe (value) VALUES ('ok')");
        $read = (string)$pdo->query('SELECT value FROM probe')->fetchColumn();
        $pdo = null;

        if ($read !== 'ok') {
            sc_add($results, $group, 'Запись в базу', 'fail', 'тестовая запись не читается обратно');
        } elseif ($mode !== 'wal') {
            sc_add($results, $group, 'Запись в базу', 'warn',
                'запись работает, но режим WAL не включается (журнал: ' . $mode . ') — похоже на сетевую файловую систему', array(
                    sc_fix('Сайт будет работать, но под нагрузкой возможны ошибки «database is locked». '
                        . 'Если они появятся — в app/core/db.php замените PRAGMA journal_mode = WAL на DELETE.'),
                ));
        } else {
            sc_add($results, $group, 'Запись в базу', 'ok', 'тестовая база в database/ создаётся, режим WAL работает');
        }
    } catch (Exception $e) {
        $pdo = null;
        sc_add($results, $group, 'Запись в базу', 'fail', 'SQLite не может создать файл в database/: ' . $e->getMessage(),
            sc_permission_fixes(array('database'), $env));
    }

    foreach (array('', '-wal', '-shm', '-journal') as $suffix) {
        if (@is_file($probe . $suffix)) {
            @unlink($probe . $suffix);
        }
    }

    $database = $dir . '/database.sqlite';

    if (!@is_file($database)) {
        sc_add($results, $group, 'Файл базы', 'info', 'database/database.sqlite ещё нет — создастся при первом запросе к сайту');
    } elseif (!@is_writable($database)) {
        sc_add($results, $group, 'Файл базы', 'fail', 'database/database.sqlite только для чтения — сайт не сможет сохранять данные',
            sc_permission_fixes(array('database'), $env));
    } else {
        sc_add($results, $group, 'Файл базы', 'ok', 'database/database.sqlite доступен на запись (' . sc_format_bytes(filesize($database)) . ')');
    }
}

function sc_format_bytes($bytes)
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' МБ';
    }

    return round($bytes / 1024) . ' КБ';
}

// ─── Проверки: файлы и права ─────────────────────────────────────────────

function sc_check_files(&$results, $env)
{
    $group = 'Файлы и права';

    if (@is_file(SC_ROOT . 'vendor/autoload.php')) {
        sc_add($results, $group, 'Зависимости Composer', 'ok', 'vendor/ установлен');
    } else {
        sc_add($results, $group, 'Зависимости Composer', 'fail', 'нет vendor/autoload.php — не выполнен composer install, почта не заработает', array(
            sc_fix('Есть SSH — выполните в корне проекта:', 'composer install --no-dev --optimize-autoloader'),
            sc_fix('SSH нет — выполните composer install --no-dev у себя на компьютере и загрузите папку vendor/ на сервер по FTP.'),
        ));
    }

    if (@is_file(SC_ROOT . 'config/local.php')) {
        sc_add($results, $group, 'Локальные настройки', 'ok', 'config/local.php есть');
    } else {
        sc_add($results, $group, 'Локальные настройки', 'fail', 'нет config/local.php — не заданы SMTP и прочие настройки сервера', array(
            sc_fix('Создайте файл из шаблона и заполните его:', 'cp config/local.example.php config/local.php'),
        ));
    }

    $ok = array();
    $bad = array();
    $badDirs = array();

    foreach (sc_writable_dirs() as $dir) {
        $path = SC_ROOT . $dir;

        if (!@is_dir($path)) {
            $bad[] = $dir . '/ — папки нет';
            $badDirs[] = $dir;
            continue;
        }

        $probe = $path . '/.server-check-' . substr(sc_random_key(), 0, 8) . '.tmp';

        if (@file_put_contents($probe, 'ok') === 2) {
            @unlink($probe);
            $ok[] = $dir . '/';
        } else {
            $bad[] = $dir . '/ — нет записи';
            $badDirs[] = $dir;
        }
    }

    $whose = $env['user'] !== '' ? ' (PHP работает от пользователя ' . $env['user'] . ')' : '';
    $cliNote = SC_IS_CLI ? ' Проверено от пользователя консоли — у веб-сервера права могут отличаться.' : '';

    if (count($bad) === 0) {
        sc_add($results, $group, 'Запись в рабочие папки', 'ok', implode(', ', $ok) . $whose . $cliNote);
    } else {
        sc_add($results, $group, 'Запись в рабочие папки', 'fail', implode('; ', $bad) . $whose . $cliNote,
            sc_permission_fixes($badDirs, $env));
    }
}

function sc_permission_fixes($dirs, $env)
{
    $list = implode(' ', $dirs);
    $owner = $env['user'] !== '' && !SC_IS_CLI ? $env['user'] : ($env['os'] === 'rhel' ? 'apache' : 'www-data');

    return array(
        sc_fix('В файловом менеджере панели хостинга создайте недостающие папки и поставьте им права 755. '
            . 'Если запись всё равно не работает — спросите поддержку, от какого пользователя работает PHP, '
            . 'и попросите сделать его владельцем папок ' . $list . '. Права 777 не ставьте.', '', 'Хостинг с панелью'),
        sc_fix('Сделайте пользователя PHP владельцем рабочих папок (выполнять в корне проекта):',
            'mkdir -p ' . $list . "\n" . 'sudo chown -R ' . $owner . ':' . $owner . ' ' . $list . "\n" . 'sudo chmod -R u+rwX ' . $list, 'VPS'),
    );
}

// ─── Проверки: веб-сервер и .htaccess ────────────────────────────────────

function sc_check_web_server(&$results, $env)
{
    $group = 'Веб-сервер и .htaccess';

    if (SC_IS_CLI && $env['options']['url'] === '') {
        sc_add($results, $group, 'Веб-сервер', 'skip',
            'в консоли не проверяется — откройте server-check.php в браузере или запустите с --url=https://ваш-сайт/');
        return;
    }

    if (!SC_IS_CLI) {
        if ($env['server'] === 'nginx') {
            sc_add($results, $group, 'Веб-сервер', 'fail', $env['software'] . ' — nginx не читает .htaccess: маршруты и закрытые папки надо описать в его конфиге',
                array(sc_fix('Добавьте в server { } сайта и перезагрузите nginx (sudo nginx -t && sudo systemctl reload nginx). '
                    . 'Полная версия — в .docs/app/deployment.md:', sc_nginx_config($env), 'VPS')));
        } elseif ($env['server'] === 'apache' || $env['server'] === 'litespeed') {
            sc_add($results, $group, 'Веб-сервер', 'ok', $env['software'] !== '' ? $env['software'] : $env['server']);
        } elseif ($env['sapi'] === 'cli-server') {
            sc_add($results, $group, 'Веб-сервер', 'info', 'встроенный сервер php -S — .htaccess не работает, для продакшена не подходит');
        } else {
            sc_add($results, $group, 'Веб-сервер', 'warn', ($env['software'] !== '' ? $env['software'] : 'неизвестен')
                . ' — проект рассчитан на Apache или LiteSpeed с .htaccess');
        }

        if (function_exists('apache_get_modules')) {
            $modules = apache_get_modules();

            if (in_array('mod_rewrite', $modules, true)) {
                sc_add($results, $group, 'Модуль mod_rewrite', 'ok', 'загружен');
            } else {
                sc_add($results, $group, 'Модуль mod_rewrite', 'fail', 'не загружен — все страницы, кроме главной, будут 404', sc_rewrite_fixes($env));
            }
        }
    }

    sc_check_http($results, $env, $group);

    $https = SC_IS_CLI ? stripos($env['options']['url'], 'https://') === 0 : sc_request_is_https();

    if ($https) {
        sc_add($results, $group, 'HTTPS', 'ok', 'сайт открыт по https');
    } else {
        sc_add($results, $group, 'HTTPS', 'warn', 'сайт открыт по http — пароль админа и cookie сессии идут открытым текстом', array(
            sc_fix('Включите бесплатный сертификат Let\'s Encrypt в панели хостинга (раздел «SSL» или «Сертификаты»).', '', 'Хостинг с панелью'),
            sc_fix('Выпустите сертификат certbot:', $env['server'] === 'nginx' ? 'sudo certbot --nginx -d ваш-домен.ru' : 'sudo certbot --apache -d ваш-домен.ru', 'VPS'),
        ));
    }
}

function sc_request_is_https()
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    // За прокси (Cloudflare, балансировщик хостинга) PHP видит http, а посетитель — https.
    return isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
}

function sc_rewrite_fixes($env)
{
    return array(
        sc_fix('Попросите поддержку включить mod_rewrite и обработку .htaccess для сайта (AllowOverride All).', '', 'Хостинг с панелью'),
        sc_fix('Включите модуль и разрешите .htaccess в настройках сайта Apache:',
            "sudo a2enmod rewrite headers\n\n# в <VirtualHost> сайта:\n<Directory \"" . rtrim(SC_ROOT, '/') . "\">\n    AllowOverride All\n    Require all granted\n</Directory>\n\nsudo systemctl reload apache2", 'VPS'),
    );
}

function sc_nginx_config($env)
{
    return "root " . rtrim(SC_ROOT, '/') . ";\n"
        . "index index.php;\n\n"
        . "location ~ ^/(storage|vendor|config|database|deploy)(/|$) { deny all; }\n"
        . "location ~ /\\.(?!well-known) { deny all; }\n"
        . "location ~ \\.(sqlite|sql|log|md|tpl)$ { deny all; }\n"
        . "location ~ ^/composer\\.(json|lock)$ { deny all; }\n\n"
        . "location / { try_files \$uri \$uri/ /index.php?\$query_string; }\n\n"
        . "location ~ ^/(index|server-check)\\.php$ {\n"
        . "    include fastcgi_params;\n"
        . "    fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;\n"
        . "    fastcgi_pass unix:/run/php/php" . $env['pkg'] . "-fpm.sock;\n"
        . "}\n"
        . "location ~ \\.php$ { deny all; }\n\n"
        . "client_max_body_size 25m;";
}

/*
HTTP-проверки: скрипт запрашивает свой же сайт и смотрит, что реально
отдаёт веб-сервер. Сначала — напрямую на адрес сервера (SERVER_ADDR:PORT),
это работает и в Docker, и там, где домен изнутри не резолвится.
Если не вышло — по домену из запроса.
*/
function sc_check_http(&$results, $env, $group)
{
    $title = 'Маршрутизация через index.php';

    if ($env['sapi'] === 'cli-server') {
        sc_add($results, $group, $title, 'skip', 'встроенный сервер php -S однопоточный — запрос к самому себе зависнет');
        return;
    }

    if (!function_exists('stream_socket_client')) {
        sc_add($results, $group, $title, 'skip', 'stream_socket_client недоступна — HTTP-проверки невозможны');
        return;
    }

    $targets = sc_http_targets($env);

    if (count($targets) === 0) {
        sc_add($results, $group, $title, 'skip', 'не удалось определить адрес сайта; для консоли укажите --url=https://ваш-сайт/');
        return;
    }

    $probePath = 'server-check-probe-' . substr(sc_random_key(), 0, 8);
    $target = null;
    $response = null;
    $errors = array();

    foreach ($targets as $candidate) {
        $attempt = sc_http_get($candidate, $candidate['base'] . $probePath);

        if ($attempt['ok']) {
            $target = $candidate;
            $response = $attempt;
            break;
        }

        $errors[] = $candidate['label'] . ': ' . $attempt['error'];
    }

    if ($target === null) {
        $manual = $targets[0]['public'];
        sc_add($results, $group, $title, 'skip', 'сервер не принимает запросы от самого себя (' . implode('; ', $errors) . ')', array(
            sc_fix('Проверьте вручную в браузере: ' . $manual . 'любая-несуществующая-страница должна показать страницу 404 сайта, '
                . 'а ' . $manual . 'config/local.php и ' . $manual . 'composer.json — ошибку 403 Forbidden.'),
        ));
        return;
    }

    $via = 'запрос к ' . $target['label'];

    if (sc_response_routed($response)) {
        sc_add($results, $group, $title, 'ok', 'несуществующий адрес обработан приложением (' . $via . ')');
    } elseif ($response['status'] >= 500) {
        sc_add($results, $group, $title, 'warn', 'ответ ' . $response['status'] . ' — .htaccess или приложение падают с ошибкой (' . $via . ')', array(
            sc_fix('Посмотрите раздел «Ошибки» в админке (/admin/logs) или storage/logs/ и журнал ошибок веб-сервера (в панели хостинга — «Логи»). '
                . 'Частая причина — директивы php_value в .htaccess при PHP-FPM: в проекте они обёрнуты в <IfModule mod_php.c>, не убирайте обёртку.'),
        ));
    } else {
        sc_add($results, $group, $title, 'fail', 'ответ ' . $response['status'] . ' от веб-сервера, а не от приложения — .htaccess не работает, все страницы, кроме главной, будут 404 (' . $via . ')',
            $env['server'] === 'nginx' ? array() : sc_rewrite_fixes($env));
    }

    sc_check_http_protected($results, $env, $group, $target);
    sc_check_http_listing($results, $env, $group, $target);
    sc_check_http_headers($results, $env, $group, $target);
}

function sc_http_targets($env)
{
    $targets = array();

    if (SC_IS_CLI) {
        $url = parse_url($env['options']['url']);

        if (!is_array($url) || empty($url['host'])) {
            return $targets;
        }

        $ssl = isset($url['scheme']) && strtolower($url['scheme']) === 'https';
        $port = isset($url['port']) ? (int)$url['port'] : ($ssl ? 443 : 80);
        $base = isset($url['path']) ? rtrim($url['path'], '/') . '/' : '/';
        $hostHeader = $url['host'] . (isset($url['port']) ? ':' . $port : '');

        $targets[] = array(
            'connect' => ($ssl ? 'ssl://' : 'tcp://') . $url['host'] . ':' . $port,
            'host'    => $hostHeader,
            'peer'    => $url['host'],
            'base'    => $base,
            'label'   => $url['host'] . ':' . $port,
            'public'  => ($ssl ? 'https://' : 'http://') . $hostHeader . $base,
        );

        return $targets;
    }

    if (empty($_SERVER['HTTP_HOST'])) {
        return $targets;
    }

    $hostHeader = (string)$_SERVER['HTTP_HOST'];
    $peer = preg_replace('/:\d+$/', '', $hostHeader);
    $ssl = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $base = str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/'));
    $base = ($base === '/' || $base === '.') ? '/' : rtrim($base, '/') . '/';
    $public = (sc_request_is_https() ? 'https://' : 'http://') . $hostHeader . $base;

    if (!empty($_SERVER['SERVER_ADDR'])) {
        $address = (string)$_SERVER['SERVER_ADDR'];
        $address = strpos($address, ':') !== false ? '[' . $address . ']' : $address;

        // SERVER_PORT при UseCanonicalName Off берётся из заголовка Host —
        // за Docker или прокси это внешний порт. Поэтому второй попыткой — стандартный.
        $ports = array();

        if (!empty($_SERVER['SERVER_PORT'])) {
            $ports[] = (int)$_SERVER['SERVER_PORT'];
        }

        $ports[] = $ssl ? 443 : 80;

        foreach (array_unique($ports) as $serverPort) {
            $targets[] = array(
                'connect' => ($ssl ? 'ssl://' : 'tcp://') . $address . ':' . $serverPort,
                'host'    => $hostHeader,
                'peer'    => $peer,
                'base'    => $base,
                'label'   => $address . ':' . $serverPort,
                'public'  => $public,
            );
        }
    }

    $port = preg_match('/:(\d+)$/', $hostHeader, $match) ? (int)$match[1] : (sc_request_is_https() ? 443 : 80);
    $publicSsl = sc_request_is_https();

    $targets[] = array(
        'connect' => ($publicSsl ? 'ssl://' : 'tcp://') . $peer . ':' . $port,
        'host'    => $hostHeader,
        'peer'    => $peer,
        'base'    => $base,
        'label'   => $peer . ':' . $port,
        'public'  => $public,
    );

    return $targets;
}

function sc_http_get($target, $path)
{
    // Запрос к самому себе: сертификат не проверяем, адрес может быть внутренним IP.
    $context = stream_context_create(array('ssl' => array(
        'verify_peer'       => false,
        'verify_peer_name'  => false,
        'allow_self_signed' => true,
        'SNI_enabled'       => true,
        'peer_name'         => $target['peer'],
    )));

    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($target['connect'], $errno, $errstr, SC_HTTP_TIMEOUT, STREAM_CLIENT_CONNECT, $context);

    if (!$socket) {
        return array('ok' => false, 'error' => $errstr !== '' ? $errstr : 'нет соединения');
    }

    stream_set_timeout($socket, SC_HTTP_TIMEOUT);
    fwrite($socket, 'GET ' . $path . " HTTP/1.0\r\n"
        . 'Host: ' . $target['host'] . "\r\n"
        . "User-Agent: server-check\r\n"
        . "Connection: close\r\n\r\n");

    $raw = '';

    while (!feof($socket) && strlen($raw) < 65536) {
        $chunk = fread($socket, 8192);

        if ($chunk === false || $chunk === '') {
            $meta = stream_get_meta_data($socket);

            if ($chunk === false || $meta['timed_out']) {
                break;
            }
        }

        $raw .= $chunk;
    }

    fclose($socket);

    if (!preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $raw, $match)) {
        return array('ok' => false, 'error' => 'нет HTTP-ответа за ' . SC_HTTP_TIMEOUT . ' с');
    }

    $parts = explode("\r\n\r\n", $raw, 2);
    $headers = array();

    foreach (array_slice(explode("\r\n", $parts[0]), 1) as $line) {
        $pair = explode(':', $line, 2);

        if (count($pair) === 2) {
            $headers[strtolower(trim($pair[0]))][] = trim($pair[1]);
        }
    }

    return array(
        'ok'      => true,
        'status'  => (int)$match[1],
        'headers' => $headers,
        'body'    => isset($parts[1]) ? $parts[1] : '',
    );
}

function sc_header($response, $name)
{
    return isset($response['headers'][$name]) ? implode(', ', $response['headers'][$name]) : '';
}

// Ответ дало приложение: config/app.php стартует сессию на каждом запросе.
function sc_response_routed($response)
{
    $sessionName = function_exists('session_name') ? session_name() : 'PHPSESSID';

    return stripos(sc_header($response, 'set-cookie'), $sessionName . '=') !== false;
}

function sc_protected_paths()
{
    $paths = array();
    $candidates = array(
        'composer.json', 'composer.lock', 'config/local.php', 'config/app.php',
        'database/database.sqlite', 'storage/logs/', 'storage/mail-log/',
        'vendor/autoload.php', 'app/core/helpers.php', 'README.md', 'deploy/post-receive',
    );

    foreach ($candidates as $path) {
        if (@file_exists(SC_ROOT . rtrim($path, '/'))) {
            $paths[] = $path;
        }
    }

    $templates = glob(SC_ROOT . 'templates/*/*.tpl');

    if (is_array($templates) && count($templates) > 0) {
        $paths[] = substr($templates[0], strlen(SC_ROOT));
    }

    // Скрытые файлы и папки в корне: .git, .env, .claude и т. п.
    $entries = @scandir(SC_ROOT);

    foreach (is_array($entries) ? $entries : array() as $entry) {
        if ($entry === '.' || $entry === '..' || $entry === '.well-known' || $entry[0] !== '.') {
            continue;
        }

        if (@is_file(SC_ROOT . $entry)) {
            $paths[] = $entry;
            continue;
        }

        $inner = $entry === '.git' && @is_file(SC_ROOT . '.git/HEAD') ? 'HEAD' : sc_first_file(SC_ROOT . $entry);

        if ($inner !== '') {
            $paths[] = $entry . '/' . $inner;
        }
    }

    return $paths;
}

function sc_first_file($dir)
{
    $entries = @scandir($dir);

    foreach (is_array($entries) ? $entries : array() as $entry) {
        if ($entry !== '.' && $entry !== '..' && @is_file($dir . '/' . $entry)) {
            return $entry;
        }
    }

    return '';
}

function sc_check_http_protected(&$results, $env, $group, $target)
{
    $exposed = array();
    $odd = array();
    $closed = 0;

    foreach (sc_protected_paths() as $path) {
        $response = sc_http_get($target, $target['base'] . str_replace('%2F', '/', rawurlencode($path)));

        if (!$response['ok']) {
            $odd[] = $path . ' (нет ответа)';
        } elseif ($response['status'] >= 200 && $response['status'] < 300) {
            $exposed[] = $path;
        } elseif (in_array($response['status'], array(401, 403, 404, 410), true)) {
            $closed++;
        } else {
            $odd[] = $path . ' (' . $response['status'] . ')';
        }
    }

    if (count($exposed) > 0) {
        $hiddenCount = count(preg_grep('/^\./', $exposed));
        $fixes = array();

        if ($hiddenCount > 0) {
            $fixes[] = sc_fix('Скрытые файлы и папки (.git, .env, служебные папки редакторов) открыты. '
                . 'Лучше не загружать их на сервер вовсе; если они нужны — закройте правилом в .htaccess сразу после RewriteEngine On:',
                'RewriteRule (^|/)\.(?!well-known/) - [F,L]');
        }

        if (count($exposed) > $hiddenCount) {
            $fixes[] = sc_fix('Служебные файлы проекта отдаются браузеру — значит, .htaccess не применяется. '
                . 'Проверьте, что он загружен на сервер (FTP-клиенты часто скрывают файлы с точкой) и что для сайта разрешён AllowOverride All.');
        }

        if ($env['server'] === 'nginx') {
            $fixes[] = sc_fix('Для nginx правила запрета описываются в его конфиге:', sc_nginx_config($env), 'VPS');
        }

        sc_add($results, $group, 'Закрытые файлы и папки', 'fail', 'открыты из браузера: ' . implode(', ', $exposed), $fixes);
    } elseif (count($odd) > 0) {
        sc_add($results, $group, 'Закрытые файлы и папки', 'warn', 'закрыто ' . $closed . ', непонятный ответ: ' . implode(', ', $odd));
    } else {
        sc_add($results, $group, 'Закрытые файлы и папки', 'ok', 'все ' . $closed . ' проверенных служебных путей отвечают 403/404');
    }
}

function sc_check_http_listing(&$results, $env, $group, $target)
{
    if (!@is_dir(SC_ROOT . 'uploads')) {
        return;
    }

    $response = sc_http_get($target, $target['base'] . 'uploads/');

    if (!$response['ok']) {
        return;
    }

    if ($response['status'] === 200 && stripos($response['body'], 'Index of') !== false) {
        sc_add($results, $group, 'Список файлов в папках', 'fail', '/uploads/ показывает список файлов — Options -Indexes не действует', array(
            sc_fix('Попросите поддержку отключить листинг каталогов (Options -Indexes) или разрешить его в .htaccess (AllowOverride All).', '', 'Хостинг с панелью'),
            sc_fix('В <Directory> сайта в настройках Apache:', 'Options -Indexes', 'VPS'),
        ));
    } else {
        sc_add($results, $group, 'Список файлов в папках', 'ok', '/uploads/ отвечает ' . $response['status'] . ', список файлов не показывается');
    }
}

function sc_check_http_headers(&$results, $env, $group, $target)
{
    if (stripos($env['htaccess'], 'Header set') === false) {
        return;
    }

    $styles = glob(SC_ROOT . 'assets/css/*.css');

    if (!is_array($styles) || count($styles) === 0) {
        return;
    }

    $path = substr($styles[0], strlen(SC_ROOT));
    $response = sc_http_get($target, $target['base'] . $path);

    if (!$response['ok'] || $response['status'] !== 200) {
        return;
    }

    if (stripos(sc_header($response, 'cache-control'), 'no-cache') !== false) {
        sc_add($results, $group, 'Заголовки кэша (mod_headers)', 'ok', $path . ': Cache-Control: ' . sc_header($response, 'cache-control'));
    } else {
        sc_add($results, $group, 'Заголовки кэша (mod_headers)', 'warn',
            'правила Header из .htaccess не действуют — после обновления CSS/JS посетители могут видеть старые версии', array(
                sc_fix('Попросите поддержку включить модуль Apache mod_headers.', '', 'Хостинг с панелью'),
                sc_fix('Включите модуль:', "sudo a2enmod headers\nsudo systemctl reload apache2", 'VPS'),
            ));
    }
}

// ─── Проверки: почта ─────────────────────────────────────────────────────

/*
Действующие настройки почты. Источник один — таблица settings в базе,
раздел /admin/smtp. В файлах проекта настроек почты нет, поэтому
и проверять здесь нечего, пока база их не отдала.
*/
function sc_mail_settings()
{
    $settings = array(
        'ready'      => false,
        'enabled'    => false,
        'host'       => '',
        'port'       => 587,
        'encryption' => 'tls',
    );

    $database = SC_ROOT . 'database/database.sqlite';

    if (!class_exists('PDO') || !is_file($database)) {
        return $settings;
    }

    $stored = array();

    try {
        $pdo = new PDO('sqlite:' . $database);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $rows = $pdo->query("SELECT key, value FROM settings WHERE key LIKE 'mail.%'");

        foreach ($rows as $row) {
            $stored[(string)$row['key']] = (string)$row['value'];
        }
    } catch (Exception $exception) {
        // Базы ещё нет или в ней нет таблицы settings — почту не настраивали.
        return $settings;
    }

    if (count($stored) === 0) {
        return $settings;
    }

    $settings['ready'] = true;
    $settings['enabled'] = isset($stored['mail.transport_enabled']) && $stored['mail.transport_enabled'] === '1';

    if (isset($stored['mail.smtp_host'])) {
        $settings['host'] = $stored['mail.smtp_host'];
    }

    if (isset($stored['mail.smtp_port'])) {
        $settings['port'] = (int)$stored['mail.smtp_port'];
    }

    if (isset($stored['mail.smtp_encryption'])) {
        $settings['encryption'] = strtolower($stored['mail.smtp_encryption']);
    }

    return $settings;
}

function sc_check_mail(&$results, $env)
{
    $group = 'Почта';
    $mail = sc_mail_settings();

    if (!$mail['ready']) {
        sc_add($results, $group, 'Отправка писем', 'warn',
            'почта ещё не настроена — письма только копируются в storage/mail-log/, сброс пароля не заработает', array(
                sc_fix('Настройте SMTP в админке: /admin/smtp — выключатель, хост, порт, логин и пароль, '
                    . 'затем кнопка «Отправить тестовое письмо». Инструкция — .docs/integrations/smtp.md.'),
            ));
        return;
    }

    if (!$mail['enabled']) {
        sc_add($results, $group, 'Отправка писем', 'warn',
            'SMTP выключен в /admin/smtp — письма только копируются в storage/mail-log/, сброс пароля не заработает', array(
                sc_fix('Включите выключатель «Отправлять письма по SMTP» в /admin/smtp.'),
            ));
        return;
    }

    $host = $mail['host'];
    $port = $mail['port'];
    $encryption = $mail['encryption'];

    if ($host === '') {
        sc_add($results, $group, 'Отправка писем', 'fail', 'SMTP включён, но хост не задан', array(
            sc_fix('Заполните хост и остальные настройки SMTP в /admin/smtp — см. .docs/integrations/smtp.md.'),
        ));
        return;
    }

    if (!function_exists('stream_socket_client')) {
        sc_add($results, $group, 'Соединение с SMTP', 'skip', 'stream_socket_client недоступна — см. «Запрещённые функции»');
        return;
    }

    // Только соединение и приветствие сервера: без логина и без отправки письма.
    $address = ($encryption === 'ssl' || $port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($address, $errno, $errstr, SC_HTTP_TIMEOUT);

    if (!$socket && preg_match('/getaddrinfo|name or service|no such host|host is unknown/i', $errstr)) {
        sc_add($results, $group, 'Соединение с SMTP', 'fail', $host . ' — такой адрес не найден (' . $errstr . ')', array(
            sc_fix('Проверьте хост SMTP в /admin/smtp: опечатка в имени или на сервере осталось локальное значение (mailpit работает только в Docker).'),
        ));
        return;
    }

    if (!$socket) {
        sc_add($results, $group, 'Соединение с SMTP', 'fail', $host . ':' . $port . ' — не соединяется' . ($errstr !== '' ? ' (' . $errstr . ')' : ''), array(
            sc_fix('Хостинги часто закрывают исходящие порты 25, 465 и 587. Попробуйте другой порт (587 с tls ↔ 465 с ssl), '
                . 'SMTP-сервер самого хостинга или попросите поддержку открыть порт ' . $port . '.'),
        ));
        return;
    }

    stream_set_timeout($socket, SC_HTTP_TIMEOUT);
    $greeting = trim((string)fgets($socket, 512));
    fwrite($socket, "QUIT\r\n");
    fclose($socket);

    if (strpos($greeting, '220') === 0) {
        sc_add($results, $group, 'Соединение с SMTP', 'ok', $host . ':' . $port . ' отвечает (логин и отправка не проверялись)');
    } else {
        sc_add($results, $group, 'Соединение с SMTP', 'warn', $host . ':' . $port . ' — соединение есть, но приветствие странное: ' . substr($greeting, 0, 80));
    }
}

// ─── Результаты ──────────────────────────────────────────────────────────

function sc_add(&$results, $group, $title, $status, $value, $fixes = array())
{
    $results[] = array(
        'group'  => $group,
        'title'  => $title,
        'status' => $status,
        'value'  => (string)$value,
        'fixes'  => $fixes,
    );
}

function sc_fix($text, $code = '', $who = '')
{
    return array('text' => $text, 'code' => $code, 'who' => $who);
}

function sc_count($results, $status)
{
    $count = 0;

    foreach ($results as $result) {
        $count += $result['status'] === $status ? 1 : 0;
    }

    return $count;
}

function sc_group_results($results)
{
    $groups = array();

    foreach ($results as $result) {
        $groups[$result['group']][] = $result;
    }

    return $groups;
}

function sc_verdict($results)
{
    $fails = sc_count($results, 'fail');
    $warns = sc_count($results, 'warn');

    if ($fails > 0) {
        return 'Сервер пока не подходит: ошибок — ' . $fails . ($warns > 0 ? ', предупреждений — ' . $warns : '');
    }

    if ($warns > 0) {
        return 'Сервер подходит, есть предупреждения: ' . $warns;
    }

    return 'Сервер подходит';
}

// ─── Вывод в консоль ─────────────────────────────────────────────────────

function sc_render_cli($results, $env)
{
    $color = $env['options']['color'];
    $labels = array(
        'ok'   => array('  OK  ', '32'),
        'warn' => array(' ВНИМ ', '33'),
        'fail' => array('ОШИБКА', '31'),
        'skip' => array('ПРОПУСК', '90'),
        'info' => array(' ИНФО ', '36'),
    );

    echo "\nПроверка сервера — PHP " . PHP_VERSION . ', ' . php_uname('s') . ' ' . php_uname('r') . "\n";
    echo "В консоли PHP может читать другой php.ini, чем веб-сервер. Итоговая проверка — в браузере.\n";

    foreach (sc_group_results($results) as $group => $items) {
        echo "\n" . sc_cli_paint($group, '1', $color) . "\n";

        foreach ($items as $item) {
            $label = $labels[$item['status']];
            echo '  ' . sc_cli_paint('[' . $label[0] . ']', $label[1], $color) . ' ' . $item['title']
                . ($item['value'] !== '' ? ' — ' . $item['value'] : '') . "\n";

            foreach ($item['fixes'] as $fix) {
                echo '           → ' . ($fix['who'] !== '' ? $fix['who'] . ': ' : '') . $fix['text'] . "\n";

                if ($fix['code'] !== '') {
                    foreach (explode("\n", $fix['code']) as $line) {
                        echo '               ' . $line . "\n";
                    }
                }
            }
        }
    }

    $fails = sc_count($results, 'fail');
    echo "\n" . sc_cli_paint(sc_verdict($results), $fails > 0 ? '31;1' : '32;1', $color) . "\n\n";

    return $fails > 0 ? 1 : 0;
}

function sc_cli_paint($text, $code, $enabled)
{
    return $enabled ? "\033[" . $code . 'm' . $text . "\033[0m" : $text;
}

// ─── Вывод в браузер ─────────────────────────────────────────────────────

function sc_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function sc_render_html($results, $env)
{
    $labels = array('ok' => 'OK', 'warn' => 'Внимание', 'fail' => 'Ошибка', 'skip' => 'Пропущено', 'info' => 'Инфо');
    $fails = sc_count($results, 'fail');
    $warns = sc_count($results, 'warn');
    $state = $fails > 0 ? 'fail' : ($warns > 0 ? 'warn' : 'ok');

    $body = '<header class="report__head report__head--' . $state . '">'
        . '<h1>' . sc_e(sc_verdict($results)) . '</h1>'
        . '<p>' . sc_e(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') . ' · PHP ' . sc_e(PHP_VERSION)
        . ' · ' . sc_e($env['software'] !== '' ? $env['software'] : $env['sapi']) . ' · ' . sc_e(date('d.m.Y H:i')) . '</p>'
        . '</header>';

    foreach (sc_group_results($results) as $group => $items) {
        $body .= '<section class="report__group"><h2>' . sc_e($group) . '</h2><ul class="report__list">';

        foreach ($items as $item) {
            $body .= '<li class="check check--' . $item['status'] . '">'
                . '<span class="check__status">' . sc_e($labels[$item['status']]) . '</span>'
                . '<div class="check__body"><strong class="check__title">' . sc_e($item['title']) . '</strong>';

            if ($item['value'] !== '') {
                $body .= '<span class="check__value">' . sc_e($item['value']) . '</span>';
            }

            if (count($item['fixes']) > 0) {
                $body .= '<div class="check__fix"><p class="check__fix-title">Как исправить</p>';

                foreach ($item['fixes'] as $fix) {
                    $body .= '<div class="fix">'
                        . ($fix['who'] !== '' ? '<span class="fix__who">' . sc_e($fix['who']) . '</span>' : '')
                        . '<p>' . sc_e($fix['text']) . '</p>'
                        . ($fix['code'] !== '' ? '<pre>' . sc_e($fix['code']) . '</pre>' : '')
                        . '</div>';
                }

                $body .= '</div>';
            }

            $body .= '</div></li>';
        }

        $body .= '</ul></section>';
    }

    $body .= '<p class="note">Страница открывается по ключу <code>SERVER_CHECK_KEY</code> из <code>config/local.php</code>. '
        . 'После проверки удалите <code>server-check.php</code> с сервера или уберите ключ — без него отчёт закрыт. '
        . 'Из консоли: <code>php server-check.php</code>.</p>';

    echo sc_html_page('Проверка сервера', $body);
}

// Автономная страница: стили внутри, чтобы отчёт не зависел от assets/.
function sc_html_page($title, $body)
{
    return '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . sc_e($title) . '</title><style>'
        . ':root{--bg:#f6f5f2;--surface:#fff;--text:#1d1d1b;--muted:#6b6a66;--line:#e2e0da;'
        . '--ok:#2f7d4f;--ok-bg:#e7f3ec;--warn:#9a6300;--warn-bg:#fbf1dc;--fail:#b3261e;--fail-bg:#fbe7e5;'
        . '--info:#35618f;--info-bg:#e6eef7;--code-bg:#f0efeb}'
        . '@media (prefers-color-scheme:dark){:root{--bg:#161615;--surface:#1f1f1d;--text:#ecebe6;--muted:#a3a19a;--line:#34332f;'
        . '--ok:#7cc79a;--ok-bg:#1c2e23;--warn:#e6b35c;--warn-bg:#33291a;--fail:#f08a82;--fail-bg:#3a1e1c;'
        . '--info:#8db4de;--info-bg:#1b2836;--code-bg:#2a2927}}'
        . '*{box-sizing:border-box}'
        . 'body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
        . 'main{max-width:880px;margin:0 auto;padding:32px 16px 48px}'
        . 'h1{font-size:22px;line-height:1.3;margin:0 0 4px}h2{font-size:13px;letter-spacing:.02em;color:var(--muted);margin:0 0 8px;font-weight:600}'
        . 'a{color:var(--info)}'
        . 'code,pre{font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:var(--code-bg);border-radius:4px}'
        . 'code{padding:1px 5px;overflow-wrap:anywhere}pre{padding:10px 12px;margin:6px 0 0;overflow-x:auto;white-space:pre}'
        . 'ol,ul{padding-left:20px}li{margin:6px 0}'
        . '.report__head{padding:20px;border-radius:8px;margin-bottom:28px;border-left:4px solid}'
        . '.report__head p{margin:0;color:var(--muted);font-size:14px}'
        . '.report__head--ok{background:var(--ok-bg);border-color:var(--ok)}'
        . '.report__head--warn{background:var(--warn-bg);border-color:var(--warn)}'
        . '.report__head--fail{background:var(--fail-bg);border-color:var(--fail)}'
        . '.report__group{margin-bottom:28px}'
        . '.report__list{list-style:none;margin:0;padding:0;background:var(--surface);border:1px solid var(--line);border-radius:8px}'
        . '.check{display:flex;gap:14px;padding:12px 16px;margin:0;border-top:1px solid var(--line)}.check:first-child{border-top:0}'
        . '.check__status{flex:0 0 88px;font-size:12px;font-weight:600;padding-top:2px}'
        . '.check--ok .check__status{color:var(--ok)}.check--warn .check__status{color:var(--warn)}'
        . '.check--fail .check__status{color:var(--fail)}.check--skip .check__status{color:var(--muted)}.check--info .check__status{color:var(--info)}'
        . '.check__body{min-width:0;flex:1}.check__title{display:block;font-weight:600}'
        . '.check__value{display:block;color:var(--muted);overflow-wrap:anywhere}'
        . '.check__fix{margin-top:10px;padding:10px 12px;border-radius:6px;background:var(--bg)}'
        . '.check__fix-title{margin:0 0 4px;font-size:13px;font-weight:600}'
        . '.fix{margin-top:8px}.fix:first-of-type{margin-top:0}.fix p{margin:0}'
        . '.fix__who{display:inline-block;font-size:12px;font-weight:600;color:var(--info);margin-bottom:2px}'
        . '.note{color:var(--muted);font-size:14px;margin-top:24px}'
        . '@media (max-width:560px){.check{flex-direction:column;gap:2px}.check__status{flex:none}}'
        . '</style></head><body><main>' . $body . '</main></body></html>';
}
