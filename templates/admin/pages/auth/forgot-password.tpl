<?php $pageTitle = 'Восстановление пароля — ' . APP_NAME; ?>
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
					<h1 class="auth__title mb-20">Восстановление пароля</h1>

					<?php if ($sent !== null): ?>
						<p class="alert alert--success" role="status"><?= e($sent) ?></p>
						<div class="actions">
							<a class="btn btn--ghost" href="<?= HOST ?>login">Ко входу</a>
							<a class="form__link" href="<?= HOST ?>forgot-password">Отправить ещё раз</a>
						</div>
					<?php else: ?>
						<p class="section__lede">Укажите email администратора — пришлём ссылку, по которой можно задать новый пароль.</p>

						<form class="form auth__form" method="post" action="<?= HOST ?>forgot-password" novalidate>
							<?= csrfField() ?>

							<div class="form__row">
								<label class="form__label" for="email">Email</label>
								<input class="input<?= isset($errors['email']) ? ' input--error' : '' ?>" type="email" id="email" name="email"
									value="<?= e($input['email']) ?>" autocomplete="email" inputmode="email" required autofocus
									<?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
								<?php if (isset($errors['email'])): ?>
									<p class="form__error" id="email-error"><?= e($errors['email']) ?></p>
								<?php endif; ?>
							</div>

							<div class="form__actions">
								<button class="btn btn--primary" type="submit">Отправить ссылку</button>
								<a class="form__link" href="<?= HOST ?>login">Вспомнили пароль?</a>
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
