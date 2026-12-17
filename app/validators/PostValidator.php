<?php

/*
Валидатор — одна функция на сущность. Принимает уже подготовленный массив
(строки прогнаны через trim, числа приведены к int) и возвращает массив
ошибок вида ['поле' => 'сообщение']. Пустой массив = данные корректны.

Валидатор не пишет в БД, не редиректит и ничего не выводит.
*/

function validatePostData(array $data): array
{
    $errors = [];

    $title = trim((string)($data['title'] ?? ''));

    if ($title === '') {
        $errors['title'] = 'Введите заголовок';
    } elseif (mb_strlen($title) > 200) {
        $errors['title'] = 'Заголовок не длиннее 200 символов';
    }

    $status = (string)($data['status'] ?? 'draft');

    if (!in_array($status, ['draft', 'published'], true)) {
        $errors['status'] = 'Выберите корректный статус';
    }

    // Slug необязателен: пустой — сгенерируется из заголовка.
    // Задан вручную — проверяем допустимые символы.
    $slug = trim((string)($data['slug'] ?? ''));

    if ($slug !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        $errors['slug'] = 'Псевдоним: только латинские буквы, цифры и дефис';
    }

    return $errors;
}
