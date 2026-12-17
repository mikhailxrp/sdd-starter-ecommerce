<?php

/*
Модель пользователей. Email хранится в нижнем регистре —
приводит его к нему вызывающий код (сервис входа, валидатор).
*/

function getUserByEmail(string $email): array|false
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getUserById(int $id): array|false
{
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function updateUserPasswordHash(int $id, string $passwordHash): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET password_hash = :password_hash, updated_at = datetime(\'now\') WHERE id = :id'
    );
    $stmt->execute([
        ':password_hash' => $passwordHash,
        ':id'            => $id,
    ]);
}

function updateUserEmail(int $id, string $email): void
{
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET email = :email, updated_at = datetime(\'now\') WHERE id = :id'
    );
    $stmt->execute([
        ':email' => $email,
        ':id'    => $id,
    ]);
}
