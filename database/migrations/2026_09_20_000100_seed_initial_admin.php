<?php

/*
Первый админ — из констант ADMIN_INITIAL_* в config/app.php.
Создаётся, только если в users нет ни одной записи: на базе, которую
перенесли с рабочего сервера, миграция ничего не делает.

Раньше это жило в seedInitialAdmin() и выполнялось при каждом запросе.
Теперь — один раз. Удалили всех пользователей из базы — админ обратно
не появится, заводите его руками.
*/

return function (PDO $pdo): void {
    $usersCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($usersCount > 0) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (email, password_hash, role) VALUES (:email, :password_hash, :role)'
    );
    $stmt->execute([
        ':email'         => mb_strtolower(ADMIN_INITIAL_EMAIL),
        ':password_hash' => password_hash(ADMIN_INITIAL_PASSWORD, PASSWORD_DEFAULT),
        ':role'          => 'admin',
    ]);
};
