<?php

/*
Журнал ошибок в админке: список дневных файлов storage/logs/errors-*.log,
разбор записей, группировка повторов, удаление.
Настройки — config/logs.php, описание модуля — .docs/modules/error-logs.md.

Пишет файлы app/core/error-logger.php. Формат записи:

    [2026-11-24 14:05:11] [Exception] Сообщение
      продолжение многострочного сообщения
      File: /абсолютный/путь/app/controllers/home.php:19
      Method: GET /blog/slug
      Trace:
      #0 …
    (пустая строка)

Дата из URL в путь не подставляется: файл ищется среди реальных
файлов папки (findErrorLog), а дата сверяется с белым шаблоном.
*/

const ERROR_LOG_FILE_PATTERN = '/^errors-(\d{4}-\d{2}-\d{2})\.log$/';
const ERROR_LOG_DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';
const ERROR_LOG_HEADER_PATTERN = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \[([^\]]*)\] ?(.*)$/';

/*
Важность по типу записи. Всё, чего нет в списке, — сообщения модулей
(Mail, Image, Files, backup…): их пишет сам код проекта.
*/
const ERROR_LOG_SEVERITY_BY_TYPE = [
    'Fatal Error'        => 'error',
    'Exception'          => 'error',
    'PHP Warning/Notice' => 'warning',
];

const ERROR_LOG_SEVERITY_LABELS = [
    'error'   => 'Ошибки',
    'warning' => 'Предупреждения PHP',
    'module'  => 'Сообщения модулей',
];

const ERROR_LOG_TYPE_LABELS = [
    'Fatal Error'        => 'Фатальная ошибка',
    'Exception'          => 'Исключение',
    'PHP Warning/Notice' => 'Предупреждение PHP',
    'Mail'               => 'Почта',
    'Image'              => 'Изображения',
    'Files'              => 'Файлы',
    'backup'             => 'Резервная копия',
    'backup-restore'     => 'Восстановление копии',
];

// ─── Файлы ───────────────────────────────────────────────────────────────

function isErrorLogDateSafe(string $date): bool
{
    return preg_match(ERROR_LOG_DATE_PATTERN, $date) === 1;
}

/*
Дневные файлы журнала, новые сверху. С подсчётом записей
по важности — файл читается построчно, целиком в память не грузится.
*/
function listErrorLogs(): array
{
    $logs = [];

    foreach (errorLogFiles() as $log) {
        $log['counts'] = countErrorLogEntries($log['path']);
        $log['total']  = array_sum($log['counts']);
        $logs[] = $log;
    }

    return $logs;
}

/*
Файл журнала за дату или null. Ищется в списке папки, а не склейкой пути.
*/
function findErrorLog(string $date): ?array
{
    if (!isErrorLogDateSafe($date)) {
        return null;
    }

    foreach (errorLogFiles() as $log) {
        if ($log['date'] === $date) {
            return $log;
        }
    }

    return null;
}

function deleteErrorLog(string $date): bool
{
    $log = findErrorLog($date);

    return $log !== null && @unlink($log['path']);
}

/*
Удаляет все дневные файлы. Возвращает, сколько удалено.
*/
function deleteAllErrorLogs(): int
{
    $deleted = 0;

    foreach (errorLogFiles() as $log) {
        if (@unlink($log['path'])) {
            $deleted++;
        }
    }

    return $deleted;
}

function getErrorLogsTotalBytes(array $logs): int
{
    return array_sum(array_column($logs, 'bytes'));
}

/*
Список файлов errors-ГГГГ-ММ-ДД.log без подсчёта записей.
*/
function errorLogFiles(): array
{
    if (!is_dir(ERROR_LOG_DIR)) {
        return [];
    }

    $logs = [];

    foreach (scandir(ERROR_LOG_DIR) ?: [] as $name) {
        if (preg_match(ERROR_LOG_FILE_PATTERN, $name, $match) !== 1) {
            continue;
        }

        $path = ERROR_LOG_DIR . $name;

        if (!is_file($path)) {
            continue;
        }

        $logs[] = [
            'name'  => $name,
            'date'  => $match[1],
            'path'  => $path,
            'bytes' => (int)filesize($path),
        ];
    }

    usort($logs, fn(array $a, array $b): int => strcmp($b['date'], $a['date']));

    return $logs;
}

function countErrorLogEntries(string $path): array
{
    $counts = ['error' => 0, 'warning' => 0, 'module' => 0];
    $handle = @fopen($path, 'rb');

    if ($handle === false) {
        return $counts;
    }

    while (($line = fgets($handle)) !== false) {
        if ($line[0] === '[' && preg_match(ERROR_LOG_HEADER_PATTERN, rtrim($line, "\r\n"), $match) === 1) {
            $counts[errorLogSeverity($match[2])]++;
        }
    }

    fclose($handle);

    return $counts;
}

// ─── Записи ──────────────────────────────────────────────────────────────

/*
Записи файла по порядку (старые сверху), как они записаны.
Файл больше ERROR_LOG_VIEW_MAX_BYTES читается с конца: разбираются
последние записи, 'truncated' => true.
*/
function readErrorLogEntries(string $path): array
{
    $bytes = (int)@filesize($path);
    $handle = @fopen($path, 'rb');

    if ($handle === false) {
        return ['entries' => [], 'truncated' => false];
    }

    $truncated = $bytes > ERROR_LOG_VIEW_MAX_BYTES;

    if ($truncated) {
        fseek($handle, -ERROR_LOG_VIEW_MAX_BYTES, SEEK_END);
        // Первая строка, скорее всего, обрезана посередине — пропускаем.
        fgets($handle);
    }

    $text = stream_get_contents($handle);
    fclose($handle);

    return [
        'entries'   => parseErrorLogText((string)$text),
        'truncated' => $truncated,
    ];
}

/*
Текст журнала → записи. Новая запись — строка «[дата] [тип] …».
Строки до «File:» — продолжение сообщения, после «Trace:» — трассировка.
Строки до первой записи (обрезанный хвост) пропускаются.
*/
function parseErrorLogText(string $text): array
{
    $entries = [];
    $entry = null;
    $inTrace = false;

    foreach (preg_split('/\r\n|\n|\r/', $text) as $line) {
        if (preg_match(ERROR_LOG_HEADER_PATTERN, $line, $match) === 1) {
            if ($entry !== null) {
                $entries[] = finishErrorLogEntry($entry);
            }

            $entry = [
                'time'    => $match[1],
                'type'    => $match[2],
                'message' => rtrim($match[3]),
                'file'    => '',
                'line'    => 0,
                'method'  => '',
                'uri'     => '',
                'trace'   => [],
            ];
            $inTrace = false;
            continue;
        }

        if ($entry === null || trim($line) === '') {
            continue;
        }

        $content = str_starts_with($line, '  ') ? substr($line, 2) : $line;

        if ($inTrace) {
            $entry['trace'][] = $content;
            continue;
        }

        if (str_starts_with($content, 'File: ') && $entry['file'] === '') {
            $location = substr($content, 6);
            $separator = strrpos($location, ':');

            if ($separator !== false && ctype_digit(substr($location, $separator + 1))) {
                $entry['file'] = substr($location, 0, $separator);
                $entry['line'] = (int)substr($location, $separator + 1);
            } else {
                $entry['file'] = $location;
            }
            continue;
        }

        if (str_starts_with($content, 'Method:') && $entry['file'] !== '') {
            $request = trim(substr($content, 7));
            $space = strpos($request, ' ');
            $entry['method'] = $space === false ? $request : substr($request, 0, $space);
            $entry['uri'] = $space === false ? '' : substr($request, $space + 1);
            continue;
        }

        if ($content === 'Trace:') {
            $inTrace = true;
            continue;
        }

        if ($entry['file'] === '') {
            $entry['message'] .= "\n" . $content;
        }
    }

    if ($entry !== null) {
        $entries[] = finishErrorLogEntry($entry);
    }

    return $entries;
}

function finishErrorLogEntry(array $entry): array
{
    $entry['severity']   = errorLogSeverity($entry['type']);
    $entry['type_label'] = errorLogTypeLabel($entry['type']);
    $entry['file_short'] = errorLogShortPath($entry['file']);
    $entry['trace']      = implode("\n", array_map('errorLogShortPath', $entry['trace']));

    return $entry;
}

/*
Отбор по важности ('' — все) и по подстроке в сообщении, файле или адресе.
*/
function filterErrorLogEntries(array $entries, string $severity, string $search): array
{
    return array_values(array_filter($entries, function (array $entry) use ($severity, $search): bool {
        if ($severity !== '' && $entry['severity'] !== $severity) {
            return false;
        }

        if ($search === '') {
            return true;
        }

        $haystack = $entry['message'] . "\n" . $entry['file_short'] . ':' . $entry['line'] . "\n" . $entry['uri'];

        return mb_stripos($haystack, $search) !== false;
    }));
}

/*
Одинаковые записи (тип, сообщение, файл и строка) — в одну группу:
ошибка в цикле или на каждой странице не растягивает список на тысячи
строк. Сверху ошибки, затем предупреждения и сообщения модулей;
внутри — частые, при равенстве — свежие.
*/
function groupErrorLogEntries(array $entries): array
{
    $groups = [];

    foreach ($entries as $entry) {
        $key = $entry['type'] . "\0" . $entry['message'] . "\0" . $entry['file'] . "\0" . $entry['line'];

        if (!isset($groups[$key])) {
            $groups[$key] = [
                'entry' => $entry,
                'count' => 0,
                'first' => $entry['time'],
                'last'  => $entry['time'],
                'uris'  => [],
            ];
        }

        $group = &$groups[$key];
        $group['count']++;
        $group['last']  = $entry['time'];
        // Детали (адрес, трассировка) — от последнего случая.
        $group['entry'] = $entry;

        $request = trim($entry['method'] . ' ' . $entry['uri']);
        if ($request !== '' && !in_array($request, $group['uris'], true) && count($group['uris']) < 5) {
            $group['uris'][] = $request;
        }
        unset($group);
    }

    $groups = array_values($groups);

    $rank = array_flip(array_keys(ERROR_LOG_SEVERITY_LABELS));

    usort($groups, fn(array $a, array $b): int =>
        [$rank[$a['entry']['severity']], $b['count'], $b['last']]
        <=> [$rank[$b['entry']['severity']], $a['count'], $a['last']]);

    return $groups;
}

// ─── Подписи ─────────────────────────────────────────────────────────────

/*
«2026-11-24» → «24 ноября 2026». Дата файла — по часам сервера,
как её записал логгер.
*/
function formatErrorLogDate(string $date): string
{
    $months = [
        1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
        'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря',
    ];

    [$year, $month, $day] = array_map('intval', explode('-', $date));

    return $day . ' ' . ($months[$month] ?? '') . ' ' . $year;
}

function formatErrorLogWeekday(string $date): string
{
    $days = ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'];
    $timestamp = strtotime($date);

    return $timestamp === false ? '' : $days[(int)date('w', $timestamp)];
}

function errorLogSeverity(string $type): string
{
    return ERROR_LOG_SEVERITY_BY_TYPE[$type] ?? 'module';
}

function errorLogTypeLabel(string $type): string
{
    return ERROR_LOG_TYPE_LABELS[$type] ?? $type;
}

/*
Путь без корня проекта: «app/controllers/home.php» читается быстрее,
чем «/var/www/html/app/controllers/home.php», и не раскрывает
устройство сервера на скриншоте.
*/
function errorLogShortPath(string $text): string
{
    return str_replace(ROOT, '', $text);
}
