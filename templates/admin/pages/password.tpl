<?php $pageTitle = 'Смена пароля — ' . APP_NAME; ?>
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
					<h1 class="auth__title">Смена пароля</h1>
					<p class="section__lede">Ссылки на сброс, отправленные раньше, после смены перестанут работать.</p>

					<form class="form auth__form" method="post" action="<?= HOST ?>admin/password" novalidate>
						<?= csrfField() ?>

						<?php
						$fieldId           = 'current_password';
						$fieldLabel        = 'Текущий пароль';
						$fieldAutocomplete = 'current-password';
						$fieldError        = $errors['current_password'] ?? null;
						$fieldHint         = null;
						include ROOT . 'templates/admin/components/password-field.tpl';

						$fieldId           = 'password';
						$fieldLabel        = 'Новый пароль';
						$fieldAutocomplete = 'new-password';
						$fieldError        = $errors['password'] ?? null;
						$fieldHint         = 'Не короче 4 символов.';
						include ROOT . 'templates/admin/components/password-field.tpl';

						$fieldId           = 'password_confirm';
						$fieldLabel        = 'Повторите новый пароль';
						$fieldAutocomplete = 'new-password';
						$fieldError        = $errors['password_confirm'] ?? null;
						$fieldHint         = null;
						include ROOT . 'templates/admin/components/password-field.tpl';
						?>

						<div class="form__actions">
							<button class="btn btn--primary" type="submit">Сменить пароль</button>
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
