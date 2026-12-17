<?php $pageTitle = 'Вход — ' . APP_NAME; ?>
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
					<?php if ($success !== null): ?>
						<p class="alert alert--success"><?= e($success) ?></p>
					<?php endif; ?>

					<h1 class="auth__title">Вход</h1>
					<p class="section__lede">Для администратора сайта. После входа откроется управление записями.</p>

					<form class="form auth__form" method="post" action="<?= HOST ?>login" novalidate>
						<?= csrfField() ?>

						<?php if (isset($errors['form'])): ?>
							<p class="alert alert--danger" role="alert"><?= e($errors['form']) ?></p>
						<?php endif; ?>

						<div class="form__row">
							<label class="form__label" for="email">Email</label>
							<input class="input<?= isset($errors['email']) ? ' input--error' : '' ?>" type="email" id="email" name="email"
								value="<?= e($input['email']) ?>" autocomplete="username" inputmode="email" required autofocus
								<?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
							<?php if (isset($errors['email'])): ?>
								<p class="form__error" id="email-error"><?= e($errors['email']) ?></p>
							<?php endif; ?>
						</div>

						<?php
						$fieldId           = 'password';
						$fieldLabel        = 'Пароль';
						$fieldAutocomplete = 'current-password';
						$fieldError        = $errors['password'] ?? null;
						$fieldHint         = null;
						include ROOT . 'templates/admin/components/password-field.tpl';
						?>

						<div class="form__actions">
							<button class="btn btn--primary" type="submit">Войти</button>
							<a class="form__link" href="<?= HOST ?>forgot-password">Забыли пароль?</a>
						</div>
					</form>
				</div>
			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
