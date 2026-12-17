<?php
$pageTitle = 'Резервные копии — ' . APP_NAME;

$backupCount = count($backups);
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

				<?php if ($success !== null): ?>
					<p class="alert alert--success"><?= e($success) ?></p>
				<?php endif; ?>
				<?php if ($error !== null): ?>
					<p class="alert alert--danger"><?= e($error) ?></p>
				<?php endif; ?>

				<div class="section__head">
					<div>
						<h1 class="section__title">Резервные копии</h1>
						<p class="section__meta">
							<?php if ($backupCount > 0): ?>
								<span class="data"><?= $backupCount ?></span>
								<?= pluralRu($backupCount, 'копия', 'копии', 'копий') ?>,
								<span class="data"><?= e(formatFileSize($totalBytes)) ?></span>.
							<?php else: ?>
								Копий пока нет.
							<?php endif; ?>
							<?php if ($freeBytes !== null): ?>
								Свободно на диске <span class="data"><?= e(formatFileSize($freeBytes)) ?></span>.
							<?php endif; ?>
						</p>
					</div>

					<?php if ($unavailable === ''): ?>
						<form class="inline-form" method="post" action="<?= HOST ?>admin/backups/create">
							<?= csrfField() ?>
							<button class="btn btn--primary" type="submit">Создать копию</button>
						</form>
					<?php endif; ?>
				</div>

				<?php if ($unavailable !== ''): ?>
					<p class="alert alert--danger"><?= e($unavailable) ?></p>
				<?php endif; ?>

				<p class="backup-note">
					В копию входят база — записи, страницы, пользователи с паролями, настройки почты — и все
					загруженные файлы. Код сайта не входит: его хранит git. Скачанный архив берегите
					как доступ к серверу: в нём хеши паролей и пароль почтового ящика.
				</p>

				<?php if ($backupCount > 0): ?>
					<div class="table-scroll">
						<table class="table backup-table">
							<thead>
								<tr>
									<th>Копия</th>
									<th>Состав</th>
									<th class="backup-table__col-num">Размер</th>
									<th class="table__col-actions"><span class="visually-hidden">Действия</span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($backups as $backup): ?>
									<?php $manifest = $backup['manifest']; ?>
									<tr>
										<td class="backup-table__main">
											<span class="backup-table__date data"><?= e(formatUtcDateTime($backup['created_at'])) ?></span>
											<span class="backup-table__sub">
												<?= e($backup['kind_label']) ?><?php if ($manifest !== null && $manifest['created_by'] !== ''): ?>. Автор: <?= e($manifest['created_by']) ?><?php endif; ?>
											</span>
											<span class="backup-table__sub backup-table__name data"><?= e($backup['name']) ?></span>
										</td>
										<td>
											<?php if ($manifest !== null): ?>
												<span class="data"><?= (int)$manifest['files_count'] ?></span>
												<?= pluralRu((int)$manifest['files_count'], 'файл', 'файла', 'файлов') ?>
												<span class="backup-table__sub">база <span class="data"><?= e(formatFileSize((int)$manifest['database_bytes'])) ?></span></span>
											<?php else: ?>
												<span class="status status--warn">Архив не распознан</span>
												<span class="backup-table__sub">Восстановить из него нельзя</span>
											<?php endif; ?>
										</td>
										<td class="backup-table__col-num backup-table__nowrap"><span class="data"><?= e(formatFileSize($backup['bytes'])) ?></span></td>
										<td class="table__actions">
											<a class="btn btn--ghost" href="<?= HOST ?>admin/backups/<?= e(rawurlencode($backup['name'])) ?>/download">Скачать</a>
											<?php if ($manifest !== null && $unavailable === ''): ?>
												<a class="btn btn--ghost" href="<?= HOST ?>admin/backups/<?= e(rawurlencode($backup['name'])) ?>/restore">Восстановить</a>
											<?php endif; ?>
											<form class="inline-form" method="post" action="<?= HOST ?>admin/backups/<?= e(rawurlencode($backup['name'])) ?>/delete"
												data-confirm="Удалить копию от <?= e(formatUtcDateTime($backup['created_at'])) ?>? Восстановить её будет нельзя.">
												<?= csrfField() ?>
												<button class="btn btn--danger" type="submit">Удалить</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php else: ?>
					<div class="empty-state">
						<p class="empty-state__text">
							Создайте первую копию перед обновлением сайта или переносом на другой сервер —
							она появится здесь, и её можно будет скачать.
						</p>
					</div>
				<?php endif; ?>

				<?php if ($unavailable === ''): ?>
					<section class="backup-upload" id="backup-upload" aria-labelledby="backup-upload-title">
						<h2 class="backup-upload__title" id="backup-upload-title">Загрузить копию</h2>
						<p class="backup-upload__hint">
							Архив, скачанный из этого раздела — с этого сайта или с другой его установки.
							Он проверяется целиком и встаёт в список выше; сайт при этом не меняется.
						</p>

						<form class="form backup-upload__form" method="post" action="<?= HOST ?>admin/backups/upload" enctype="multipart/form-data">
							<?= csrfField() ?>
							<div class="form__row">
								<label class="form__label" for="backup">Файл архива</label>
								<input class="file-input<?= $uploadError !== null ? ' file-input--error' : '' ?>" type="file" id="backup" name="backup"
									accept=".zip,application/zip" required
									aria-describedby="backup-hint<?= $uploadError !== null ? ' backup-error' : '' ?>"
									<?= $uploadError !== null ? 'aria-invalid="true"' : '' ?>>
								<p class="form__hint" id="backup-hint">
									ZIP до <?= e(formatFileSize($uploadLimit)) ?>. Архив крупнее положите
									в папку <span class="data">storage/backups</span> по FTP или SSH — он появится в списке.
								</p>
								<?php if ($uploadError !== null): ?>
									<p class="form__error" id="backup-error"><?= e($uploadError) ?></p>
								<?php endif; ?>
							</div>
							<div class="form__actions">
								<button class="btn btn--ghost" type="submit">Загрузить и проверить</button>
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
