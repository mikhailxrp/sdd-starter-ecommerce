<?php $pageTitle = 'Новый пароль — ' . APP_NAME; ?>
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
					<?php if (!$isValidLink): ?>
						<h1 class="auth__title">Ссылка не работает</h1>
						<p class="section__lede">Она устарела, уже была использована или скопирована не целиком. Запросите новую — старые ссылки после этого перестают действовать.</p>
						<div class="actions">
							<a class="btn btn--primary" href="<?= HOST ?>forgot-password">Запросить новую ссылку</a>
							<a class="form__link" href="<?= HOST ?>login">Ко входу</a>
						</div>
					<?php else: ?>
						<h1 class="auth__title">Новый пароль</h1>
						<p class="section__lede">После сохранения вы сразу войдёте в админку.</p>

						<form class="form auth__form" method="post" action="<?= HOST ?>reset-password/<?= e($resetToken) ?>" novalidate>
							<?= csrfField() ?>

							<?php
							$fieldId           = 'password';
							$fieldLabel        = 'Новый пароль';
							$fieldAutocomplete = 'new-password';
							$fieldError        = $errors['password'] ?? null;
							$fieldHint         = 'Не короче 4 символов.';
							include ROOT . 'templates/admin/components/password-field.tpl';

							$fieldId           = 'password_confirm';
							$fieldLabel        = 'Повторите пароль';
							$fieldAutocomplete = 'new-password';
							$fieldError        = $errors['password_confirm'] ?? null;
							$fieldHint         = null;
							include ROOT . 'templates/admin/components/password-field.tpl';
							?>

							<div class="form__actions">
								<button class="btn btn--primary" type="submit">Сохранить пароль</button>
							</div>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
