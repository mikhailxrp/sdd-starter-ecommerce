<?php $pageTitle = 'Смена email — ' . APP_NAME; ?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/admin/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/admin/partials/header.tpl'; ?>

	<main class="page">
		<section class="section">
			<div class="container">
				<div class="auth">
					<h1 class="auth__title">Смена email</h1>
					<p class="section__lede">По этому адресу выполняется вход и приходит ссылка на сброс пароля. Уведомление о смене уйдёт на прежний адрес.</p>

					<form class="form auth__form" method="post" action="<?= HOST ?>admin/email" novalidate>
						<?= csrfField() ?>

						<div class="form__row">
							<label class="form__label" for="email">Новый email</label>
							<input class="input<?= isset($errors['email']) ? ' input--error' : '' ?>" type="email" id="email" name="email"
								value="<?= e($input['email']) ?>" autocomplete="username" inputmode="email" required autofocus
								<?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
							<?php if (isset($errors['email'])): ?>
								<p class="form__error" id="email-error"><?= e($errors['email']) ?></p>
							<?php endif; ?>
						</div>

						<?php
						$fieldId           = 'current_password';
						$fieldLabel        = 'Текущий пароль';
						$fieldAutocomplete = 'current-password';
						$fieldError        = $errors['current_password'] ?? null;
						$fieldHint         = 'Пароль подтверждает, что адрес меняете вы.';
						include ROOT . 'templates/admin/components/password-field.tpl';
						?>

						<div class="form__actions">
							<button class="btn btn--primary" type="submit">Сменить email</button>
							<a class="btn btn--ghost" href="<?= HOST ?>admin">Отмена</a>
						</div>
					</form>
				</div>
			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
