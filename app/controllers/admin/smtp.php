<?php

/*
Раздел «Почта»: настройки SMTP и проверка отправки.
Защита — в под-роутере app/controllers/admin/index.php.

Два действия одной формы:
  save — сохранить настройки в таблицу settings;
  test — отправить тестовое письмо введёнными настройками, ничего не сохраняя.

Пароль в форму не возвращается: наружу уходит только признак
«пароль сохранён». Пустое поле пароля означает «оставить прежний».
*/

require ROOT . 'app/services/mail-settings.php';
require ROOT . 'app/services/mail.php';
require ROOT . 'app/validators/SmtpValidator.php';

$current = mailSettings();
$errors  = [];
$input   = $current;

/*
Пароль, введённый ради проверки письма, но ещё не сохранённый.
Живёт в сессии до сохранения или до ухода со страницы — иначе после
успешной проверки его пришлось бы набирать заново.
*/
$pendingPassword = (string)($_SESSION['smtp_pending_password'] ?? '');

if (isPost()) {
    if (!verifyCsrfToken($_POST['_csrf'] ?? '')) {
        abort404();
    }

    $action = (string)($_POST['action'] ?? 'save');

    $input = [
        'transport_enabled' => isset($_POST['transport_enabled']),
        'from'              => trim((string)($_POST['from'] ?? '')),
        'host'              => trim((string)($_POST['host'] ?? '')),
        'port'              => (int)trim((string)($_POST['port'] ?? '')),
        'encryption'        => trim((string)($_POST['encryption'] ?? '')),
        'username'          => trim((string)($_POST['username'] ?? '')),
        'password'          => trim((string)($_POST['password'] ?? '')),
        'timeout'           => (int)trim((string)($_POST['timeout'] ?? '')),
    ];

    /*
    Пустой логин — сервер без авторизации: пароль стирается вместе с ним,
    иначе от Mailpit нельзя было бы вернуться к прежнему состоянию.
    Иначе пустое поле означает «пароль не меняли».
    */
    if ($input['username'] === '') {
        $input['password'] = '';
    } elseif ($input['password'] === '') {
        $input['password'] = $pendingPassword !== '' ? $pendingPassword : (string)$current['password'];
    }

    $errors = validateMailSettingsData($input);

    if (empty($errors) && $action === 'test') {
        // Смысл проверки — чтобы письмо ушло, поэтому выключенный
        // транспорт на неё не влияет.
        $testSettings = ['transport_enabled' => true] + $input;
        $testError    = sendTestMail(currentUserEmail(), $testSettings);

        if ($testError === '') {
            setFlash('success', 'Тестовое письмо отправлено на ' . currentUserEmail()
                . '. Настройки при проверке не сохраняются — нажмите «Сохранить».');
        } else {
            setFlash('danger', 'Письмо не ушло: ' . $testError);
        }

        $_SESSION['smtp_pending_password'] = $input['password'];

        // Введённое, но не сохранённое — обратно в форму после редиректа.
        setFlash('smtp_input', json_encode($input, JSON_UNESCAPED_UNICODE));
        redirectTo('admin/smtp');
    }

    if (empty($errors) && $action === 'save') {
        unset($_SESSION['smtp_pending_password']);
        saveMailSettings($input);
        setFlash('success', 'Настройки почты сохранены.');
        redirectTo('admin/smtp');
    }
}

// После проверки письма форма восстанавливается из сессии, а не из базы.
$restored = getFlash('smtp_input');

if (!isPost() && $restored !== null) {
    $decoded = json_decode($restored, true);

    if (is_array($decoded)) {
        $input = $decoded + $input;
    }
}

// Пароль из шаблона не выводится ни при каких условиях.
$hasStoredPassword = (string)$current['password'] !== '';
unset($input['password']);

renderTemplate('admin/pages/smtp.tpl', [
    'errors'             => $errors,
    'input'              => $input,
    'hasStoredPassword'  => $hasStoredPassword,
    'hasPendingPassword' => $pendingPassword !== '',
    'testEmail'          => currentUserEmail(),
    'success'            => getFlash('success'),
    'danger'             => getFlash('danger'),
]);
