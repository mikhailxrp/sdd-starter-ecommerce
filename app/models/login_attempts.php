<?php

/*
Неудачные попытки входа — для блокировки перебора пароля.
Ключ — пара email + IP.
*/

function addLoginAttempt(string $email, string $ip): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (:email, :ip)');
    $stmt->execute([
        ':email' => $email,
        ':ip'    => $ip,
    ]);
}

function countRecentLoginAttempts(string $email, string $ip, int $minutes): int
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = :email AND ip = :ip AND created_at > datetime(\'now\', :period)'
    );
    $stmt->execute([
        ':email'  => $email,
        ':ip'     => $ip,
        ':period' => '-' . $minutes . ' minutes',
    ]);

    return (int)$stmt->fetchColumn();
}

function clearLoginAttempts(string $email, string $ip): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE email = :email AND ip = :ip');
    $stmt->execute([
        ':email' => $email,
        ':ip'    => $ip,
    ]);
}

function deleteOldLoginAttempts(int $days): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE created_at < datetime(\'now\', :period)');
    $stmt->execute([':period' => '-' . $days . ' days']);
}
