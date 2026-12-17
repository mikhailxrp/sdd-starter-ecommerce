<?php

/*
Модель настроек: таблица settings — плоское хранилище «ключ → строка».
Ключ с точкой обозначает раздел: smtp.host, mail.from.

Смысл значений модель не знает: их разбирает сервис раздела
(например app/services/mail-settings.php).
*/

/*
Все настройки одного раздела: getSettingsByPrefix('smtp.') → ['smtp.host' => '…'].
Один запрос на страницу — настройки читаются пачкой, не по одной.
*/
function getSettingsByPrefix(string $prefix): array
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT key, value FROM settings WHERE key LIKE :prefix');
    $stmt->execute([':prefix' => $prefix . '%']);

    $settings = [];

    foreach ($stmt->fetchAll() as $row) {
        $settings[(string)$row['key']] = (string)$row['value'];
    }

    return $settings;
}

/*
Запись пачкой в одной транзакции: половина сохранённых настроек
почты хуже, чем ни одной.
*/
function saveSettings(array $values): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO settings (key, value) VALUES (:key, :value)
         ON CONFLICT(key) DO UPDATE SET value = :value, updated_at = datetime(\'now\')'
    );

    $pdo->beginTransaction();

    foreach ($values as $key => $value) {
        $stmt->execute([
            ':key'   => (string)$key,
            ':value' => (string)$value,
        ]);
    }

    $pdo->commit();
}
