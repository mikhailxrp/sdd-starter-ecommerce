<?php
$pageTitle = 'Почта — ' . APP_NAME;

// Подсказка под рядом пресетов: если хост совпал с известным сервером,
// показываем его сразу, до всякого JS.
$activePreset = '';

foreach (SMTP_PRESETS as $presetKey => $preset) {
	if ($preset['host'] !== '' && $preset['host'] === $input['host']) {
		$activePreset = $presetKey;
		break;
	}
}

$passwordHint = $hasPendingPassword
	? 'Пароль из последней проверки запомнен до сохранения — поле можно оставить пустым.'
	: ($hasStoredPassword
		? 'Пароль сохранён. Пустое поле — оставить прежний.'
		: 'Для Gmail и Яндекса это пароль приложения, а не пароль от аккаунта.');
?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/admin/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/admin/partials/header.tpl'; ?>

	<main class="page">
		<section class="section">
			<div class="container container--narrow">

				<?php if ($success !== null): ?>
					<p class="alert alert--success"><?= e($success) ?></p>
				<?php endif; ?>
				<?php if ($danger !== null): ?>
					<p class="alert alert--danger"><?= e($danger) ?></p>
				<?php endif; ?>

				<h1 class="section__title">Почта</h1>
				<p class="section__lede">
					Отсюда уходят письма проекта — ссылка на сброс пароля и уведомление о смене email.
					Настройки хранятся в базе и задаются только здесь: в файлах проекта их нет.
					Копия каждого письма в любом случае остаётся в <span class="data">storage/mail-log/</span>.
				</p>

				<form class="form" method="post" action="<?= HOST ?>admin/smtp">
					<?= csrfField() ?>

					<label class="toggle-field">
						<input class="toggle-field__control" type="checkbox" name="transport_enabled" value="1"
							data-smtp-toggle <?= $input['transport_enabled'] ? 'checked' : '' ?>>
						<span class="toggle-field__text">
							<span class="toggle-field__title">Отправлять письма по SMTP</span>
							<span class="toggle-field__hint">
								Выключено — письма никуда не уходят и только пишутся в лог.
								Сброс пароля в этом режиме не работает: ссылку придётся доставать из лога.
							</span>
						</span>
					</label>

					<div class="form__section" data-smtp-fields>
						<div class="presets">
							<span class="form__label" id="presets-label">Быстрая настройка</span>
							<div class="presets__list" role="group" aria-labelledby="presets-label">
								<?php foreach (SMTP_PRESETS as $presetKey => $preset): ?>
									<button class="presets__button" type="button"
										data-smtp-preset="<?= e(json_encode($preset, JSON_UNESCAPED_UNICODE)) ?>"
										aria-pressed="<?= $activePreset === $presetKey ? 'true' : 'false' ?>">
										<?= e($preset['label']) ?>
									</button>
								<?php endforeach; ?>
							</div>
							<p class="presets__hint" data-smtp-preset-hint>
								<?= $activePreset !== '' ? e(SMTP_PRESETS[$activePreset]['hint']) : 'Кнопка подставит хост, порт и шифрование. Логин, пароль и отправитель — всегда свои.' ?>
							</p>
						</div>

						<div class="form__row">
							<label class="form__label" for="from">Адрес отправителя</label>
							<input class="input<?= isset($errors['from']) ? ' input--error' : '' ?>" type="email" id="from" name="from"
								value="<?= e((string)$input['from']) ?>" inputmode="email" autocomplete="off"
								<?= isset($errors['from']) ? 'aria-invalid="true" aria-describedby="from-error"' : '' ?>>
							<p class="form__hint">Подставляется в поле «От кого». Имя отправителя берётся из названия сайта — <?= e(APP_NAME) ?>.</p>
							<?php if (isset($errors['from'])): ?>
								<p class="form__error" id="from-error"><?= e($errors['from']) ?></p>
							<?php endif; ?>
						</div>

						<div class="form__row">
							<label class="form__label" for="host">Хост SMTP-сервера</label>
							<input class="input input--mono<?= isset($errors['host']) ? ' input--error' : '' ?>" type="text" id="host" name="host"
								value="<?= e((string)$input['host']) ?>" autocomplete="off" spellcheck="false"
								<?= isset($errors['host']) ? 'aria-invalid="true" aria-describedby="host-error"' : '' ?>>
							<?php if (isset($errors['host'])): ?>
								<p class="form__error" id="host-error"><?= e($errors['host']) ?></p>
							<?php endif; ?>
						</div>

						<div class="form__grid">
							<div class="form__row">
								<label class="form__label" for="port">Порт</label>
								<input class="input input--mono<?= isset($errors['port']) ? ' input--error' : '' ?>" type="text" id="port" name="port"
									value="<?= (int)$input['port'] !== 0 ? (int)$input['port'] : '' ?>" inputmode="numeric" autocomplete="off"
									<?= isset($errors['port']) ? 'aria-invalid="true" aria-describedby="port-error"' : '' ?>>
								<?php if (isset($errors['port'])): ?>
									<p class="form__error" id="port-error"><?= e($errors['port']) ?></p>
								<?php endif; ?>
							</div>

							<div class="form__row">
								<label class="form__label" for="encryption">Шифрование</label>
								<span class="select">
									<select class="input<?= isset($errors['encryption']) ? ' input--error' : '' ?>" id="encryption" name="encryption">
										<option value="tls" <?= $input['encryption'] === 'tls' ? 'selected' : '' ?>>TLS (обычно 587)</option>
										<option value="ssl" <?= $input['encryption'] === 'ssl' ? 'selected' : '' ?>>SSL (обычно 465)</option>
										<option value="" <?= $input['encryption'] === '' ? 'selected' : '' ?>>Без шифрования</option>
									</select>
								</span>
								<?php if (isset($errors['encryption'])): ?>
									<p class="form__error"><?= e($errors['encryption']) ?></p>
								<?php endif; ?>
							</div>

							<div class="form__row">
								<label class="form__label" for="timeout">Таймаут, сек</label>
								<input class="input input--mono<?= isset($errors['timeout']) ? ' input--error' : '' ?>" type="text" id="timeout" name="timeout"
									value="<?= (int)$input['timeout'] !== 0 ? (int)$input['timeout'] : '' ?>" inputmode="numeric" autocomplete="off"
									<?= isset($errors['timeout']) ? 'aria-invalid="true" aria-describedby="timeout-error"' : '' ?>>
								<?php if (isset($errors['timeout'])): ?>
									<p class="form__error" id="timeout-error"><?= e($errors['timeout']) ?></p>
								<?php endif; ?>
							</div>
						</div>

						<div class="form__row">
							<label class="form__label" for="username">Логин</label>
							<input class="input input--mono<?= isset($errors['username']) ? ' input--error' : '' ?>" type="text" id="username" name="username"
								value="<?= e((string)$input['username']) ?>" autocomplete="off" spellcheck="false">
							<p class="form__hint">Обычно полный адрес ящика. Пустой логин — сервер без авторизации, тогда и пароль стирается.</p>
						</div>

						<?php
						$fieldId           = 'password';
						$fieldLabel        = 'Пароль';
						$fieldAutocomplete = 'new-password';
						$fieldRequired     = false;
						$fieldError        = $errors['password'] ?? null;
						$fieldHint         = $passwordHint;
						include ROOT . 'templates/admin/components/password-field.tpl';
						?>
					</div>

					<div class="form__actions">
						<button class="btn btn--primary" type="submit" name="action" value="save">Сохранить</button>
						<button class="btn btn--ghost" type="submit" name="action" value="test">Отправить тестовое письмо</button>
					</div>
					<p class="form__hint">
						Проверка отправит письмо на <span class="data"><?= e($testEmail) ?></span> теми настройками,
						что сейчас в форме, и ничего не сохранит.
					</p>
				</form>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
