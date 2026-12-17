<?php
$pageTitle = 'Восстановление из копии — ' . APP_NAME;

$manifest   = $backup['manifest'];
$canRestore = $unavailable === '' && $manifest !== null && $schema !== null && $schema['unknown'] === [];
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
			<div class="container">

				<a class="back-link" href="<?= HOST ?>admin/backups">Все копии</a>

				<div class="section__head">
					<div>
						<h1 class="section__title">Восстановление из копии</h1>
						<p class="section__meta">
							от <span class="data"><?= e(formatUtcDateTime($backup['created_at'])) ?></span>
						</p>
					</div>
				</div>

				<dl class="meta-list">
					<div class="meta-list__row">
						<dt class="meta-list__term">Файл</dt>
						<dd class="meta-list__value"><span class="data"><?= e($backup['name']) ?></span>, <span class="data"><?= e(formatFileSize($backup['bytes'])) ?></span></dd>
					</div>
					<div class="meta-list__row">
						<dt class="meta-list__term">Откуда</dt>
						<dd class="meta-list__value">
							<?= e($backup['kind_label']) ?><?php if ($manifest !== null && $manifest['created_by'] !== ''): ?>. Автор: <?= e($manifest['created_by']) ?><?php endif; ?>
							<?php if ($manifest !== null && $manifest['app_name'] !== '' && $manifest['app_name'] !== APP_NAME): ?>
								<span class="meta-list__warning">Копия сайта «<?= e($manifest['app_name']) ?>» — не этого. Проверьте, что выбрали нужный архив.</span>
							<?php endif; ?>
						</dd>
					</div>
					<?php if ($manifest !== null): ?>
						<div class="meta-list__row">
							<dt class="meta-list__term">Состав</dt>
							<dd class="meta-list__value">
								база <span class="data"><?= e(formatFileSize($manifest['database_bytes'])) ?></span>,
								<span class="data"><?= (int)$manifest['files_count'] ?></span>
								<?= pluralRu((int)$manifest['files_count'], 'загруженный файл', 'загруженных файла', 'загруженных файлов') ?>
								(<span class="data"><?= e(formatFileSize($manifest['files_bytes'])) ?></span>)
							</dd>
						</div>
						<div class="meta-list__row">
							<dt class="meta-list__term">Схема базы</dt>
							<dd class="meta-list__value">
								<?php if ($schema['unknown'] !== []): ?>
									Копия сделана более новой версией сайта.
									<span class="meta-list__warning">Восстановить нельзя: обновите код сайта до версии, где есть миграции <?= e(implode(', ', $schema['unknown'])) ?>.</span>
								<?php elseif ($schema['pending'] !== []): ?>
									Копия от более старой версии сайта: после распаковки к базе применятся
									<span class="data"><?= count($schema['pending']) ?></span>
									<?= pluralRu(count($schema['pending']), 'миграция', 'миграции', 'миграций') ?>.
								<?php else: ?>
									Совпадает с текущей.
								<?php endif; ?>
							</dd>
						</div>
					<?php endif; ?>
				</dl>

				<?php if ($unavailable !== ''): ?>
					<p class="alert alert--danger"><?= e($unavailable) ?></p>
				<?php elseif ($manifest === null): ?>
					<p class="alert alert--danger">Архив не распознан как резервная копия этого сайта — восстановить из него нельзя.</p>
				<?php endif; ?>

				<?php if ($canRestore): ?>
					<section class="backup-restore" aria-labelledby="restore-title">
						<h2 class="backup-restore__title" id="restore-title">Что произойдёт</h2>
						<ul class="backup-restore__list">
							<li>Записи, страницы, пользователи, пароли и настройки почты заменятся данными из копии.
								Всё, что появилось после её создания, пропадёт с сайта.</li>
							<li>Загруженные файлы заменятся файлами из копии.</li>
							<li>Перед этим автоматически создаётся копия текущего состояния — к нему можно будет вернуться.</li>
							<li>После восстановления вы выйдете из админки. Войдите с паролем, который действовал на момент создания копии.</li>
						</ul>

						<form class="form backup-restore__form" method="post" action="<?= HOST ?>admin/backups/<?= e(rawurlencode($backup['name'])) ?>/restore"
							data-confirm="Заменить данные сайта данными из копии от <?= e(formatUtcDateTime($backup['created_at'])) ?>?">
							<?= csrfField() ?>

							<?php
							$fieldId           = 'password';
							$fieldLabel        = 'Ваш пароль';
							$fieldAutocomplete = 'current-password';
							$fieldError        = $errors['password'] ?? null;
							$fieldHint         = 'Подтверждение, что восстановление запускаете вы.';
							include ROOT . 'templates/admin/components/password-field.tpl';
							?>

							<div class="form__actions">
								<button class="btn btn--danger" type="submit">Восстановить сайт из копии</button>
								<a class="btn btn--ghost" href="<?= HOST ?>admin/backups">Отмена</a>
							</div>
						</form>
					</section>
				<?php endif; ?>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
