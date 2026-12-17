<?php

/*
Ссылки на сброс пароля. В БД лежит только SHA-256 от токена:
утечка базы не даёт готовых ссылок. Время — UTC, как datetime('now').
*/

function createPasswordReset(int $userId, string $tokenHash, int $lifetimeMinutes): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO password_resets (user_id, token_hash, expires_at)
         VALUES (:user_id, :token_hash, datetime(\'now\', :lifetime))'
    );
    $stmt->execute([
        ':user_id'    => $userId,
        ':token_hash' => $tokenHash,
        ':lifetime'   => '+' . $lifetimeMinutes . ' minutes',
    ]);
}

/*
Действующая ссылка: не использована и не истекла.
*/
function getActivePasswordResetByTokenHash(string $tokenHash): array|false
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM password_resets
         WHERE token_hash = :token_hash
           AND used_at = \'\'
           AND expires_at > datetime(\'now\')
         LIMIT 1'
    );
    $stmt->execute([':token_hash' => $tokenHash]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function countRecentPasswordResets(int $userId, int $minutes): int
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM password_resets
         WHERE user_id = :user_id AND created_at > datetime(\'now\', :period)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':period'  => '-' . $minutes . ' minutes',
    ]);

    return (int)$stmt->fetchColumn();
}

/*
Гасит все неиспользованные ссылки пользователя: при новом запросе
и после любой смены пароля старые письма перестают работать.
*/
function invalidateUserPasswordResets(int $userId): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'UPDATE password_resets SET used_at = datetime(\'now\')
         WHERE user_id = :user_id AND used_at = \'\''
    );
    $stmt->execute([':user_id' => $userId]);
}
