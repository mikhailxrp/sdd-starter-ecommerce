<?php

/*
Валидаторы форм входа, сброса и смены пароля.
Требование к паролю одно — не короче PASSWORD_MIN_LENGTH символов.
*/

const PASSWORD_MIN_LENGTH = 4;

function validateLoginData(array $data): array
{
    $errors = validateEmailField((string)($data['email'] ?? ''));

    if ((string)($data['password'] ?? '') === '') {
        $errors['password'] = 'Введите пароль';
    }

    return $errors;
}

function validateForgotPasswordData(array $data): array
{
    return validateEmailField((string)($data['email'] ?? ''));
}

/*
Новый пароль и его повтор — для сброса по ссылке.
*/
function validateNewPasswordData(array $data): array
{
    $errors   = [];
    $password = (string)($data['password'] ?? '');

    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors['password'] = 'Пароль — не короче ' . PASSWORD_MIN_LENGTH . ' символов';
    } elseif ($password !== (string)($data['password_confirm'] ?? '')) {
        $errors['password_confirm'] = 'Пароли не совпадают';
    }

    return $errors;
}

/*
Смена пароля в админке: плюс текущий пароль. Верен ли он —
проверяет контроллер через сервис, валидатор в БД не ходит.
*/
function validatePasswordChangeData(array $data): array
{
    $errors = [];

    if ((string)($data['current_password'] ?? '') === '') {
        $errors['current_password'] = 'Введите текущий пароль';
    }

    return $errors + validateNewPasswordData($data);
}

/*
Смена email в админке: новый адрес + текущий пароль для подтверждения.
Занят ли адрес и верен ли пароль — проверяет контроллер через сервисы,
валидатор в БД не ходит.
*/
function validateEmailChangeData(array $data): array
{
    $errors = validateEmailField((string)($data['email'] ?? ''));

    if ((string)($data['current_password'] ?? '') === '') {
        $errors['current_password'] = 'Введите текущий пароль';
    }

    return $errors;
}

function validateEmailField(string $email): array
{
    if ($email === '') {
        return ['email' => 'Введите email'];
    }

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['email' => 'Проверьте email: похоже, в адресе опечатка'];
    }

    return [];
}
