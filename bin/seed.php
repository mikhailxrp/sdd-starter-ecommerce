<?php

/*
Заполнение пустой базы демо-контентом: php bin/seed.php

Рабочая база (database/database.sqlite) в git не попадает, поэтому свежая
копия проекта разворачивается пустой. Схему накатывает php migrate.php,
содержимое — этот скрипт.

Запускается только вручную и только из консоли. Автоматического вызова
нет нигде: иначе демо-записи появились бы на боевом сайте при первом же
запросе к нему.

Скрипт идемпотентен: запись с таким slug уже есть — пропускается.
Если в таблице лежит что-то постороннее (не демо-записи), эта сущность
пропускается целиком и ничего не пишется — это чужой контент.

Данные — в database/seeds/: demo-posts.php, demo-pages.php.
Новая демо-сущность — свой файл в seeds и своя строка в $entities ниже.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/app.php';

if (is_file(ROOT . 'config/local.php')) {
    require ROOT . 'config/local.php';
}

require ROOT . 'config/database.php';
require ROOT . 'app/core/db.php';
require ROOT . 'app/models/posts.php';
require ROOT . 'app/models/pages.php';

$entities = [
    [
        'title'  => 'Записи блога',
        'seed'   => 'demo-posts.php',
        'all'    => 'getAllPosts',
        'create' => 'createPost',
    ],
    [
        'title'  => 'Статические страницы',
        'seed'   => 'demo-pages.php',
        'all'    => 'getAllPages',
        'create' => 'createPage',
    ],
];

$fields  = ['title', 'slug', 'excerpt', 'content', 'status'];
$failed  = false;

foreach ($entities as $entity) {
    echo $entity['title'], ":\n";

    $rows      = require ROOT . 'database/seeds/' . $entity['seed'];
    $seedSlugs = array_column($rows, 'slug');
    $existing  = array_column(($entity['all'])(), 'slug');
    $foreign   = array_diff($existing, $seedSlugs);

    if ($foreign !== []) {
        fwrite(STDERR, "  В таблице уже есть записи, созданные не сидом:\n");

        foreach ($foreign as $slug) {
            fwrite(STDERR, '    ' . $slug . "\n");
        }

        fwrite(STDERR, "  Пропущено целиком. Чужой контент сид не трогает.\n\n");
        $failed = true;
        continue;
    }

    $added   = 0;
    $skipped = 0;

    foreach ($rows as $row) {
        if (in_array($row['slug'], $existing, true)) {
            echo '  - пропущено: ', $row['slug'], "\n";
            $skipped++;
            continue;
        }

        ($entity['create'])(array_intersect_key($row, array_flip($fields)));

        echo '  + добавлено: ', $row['slug'], "\n";
        $added++;
    }

    echo "  Добавлено: {$added}, пропущено: {$skipped}.\n\n";
}

if ($failed) {
    exit(1);
}

echo "Готово.\n";
