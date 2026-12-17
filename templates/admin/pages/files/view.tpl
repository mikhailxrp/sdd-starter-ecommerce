<?php
$fileName  = $file['original_name'] !== '' ? $file['original_name'] : 'Файл #' . (int)$file['id'];
$pageTitle = $fileName . ' — Файлы — ' . APP_NAME;
$isUsed    = !empty($usages);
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

				<?php if ($error !== null): ?>
					<p class="alert alert--danger"><?= e($error) ?></p>
				<?php endif; ?>

				<a class="back-link" href="<?= HOST ?>admin/files">Все файлы</a>

				<div class="file-card">
					<div class="file-card__preview">
						<?php
						$thumbPreview = $preview;
						$thumbMime    = $file['mime_type'];
						$thumbSizes   = '(min-width: 900px) 320px, 100vw';
						$thumbClass   = 'file-thumb--lg';
						$thumbEager   = true;
						include ROOT . 'templates/admin/components/file-thumb.tpl';
						?>
					</div>

					<div class="file-card__body">
						<h1 class="file-card__title"><?= e($fileName) ?></h1>

						<dl class="meta-list">
							<div class="meta-list__row">
								<dt class="meta-list__term">Модуль / пресет</dt>
								<dd class="meta-list__value"><?= e($file['module']) ?><?= $file['preset'] !== '' ? ' / ' . e($file['preset']) : '' ?></dd>
							</div>
							<div class="meta-list__row">
								<dt class="meta-list__term">На диске</dt>
								<dd class="meta-list__value">
									<span class="data"><?= e(formatFileSize($diskBytes)) ?></span>
									в <?= count($variants) ?> <?= pluralRu(count($variants), 'файле', 'файлах', 'файлах') ?>
									<?php if ($missingCount > 0): ?>
										<span class="meta-list__warning">
											<?= $missingCount ?> <?= pluralRu($missingCount, 'файла', 'файлов', 'файлов') ?> нет на диске
										</span>
									<?php endif; ?>
								</dd>
							</div>
							<div class="meta-list__row">
								<dt class="meta-list__term">Загружен</dt>
								<dd class="meta-list__value">
									<span class="data"><?= e(formatUtcDateTime($file['created_at'])) ?></span>,
									<?= $uploaderEmail !== '' ? e($uploaderEmail) : 'автор неизвестен' ?>
								</dd>
							</div>
							<div class="meta-list__row">
								<dt class="meta-list__term">Где используется</dt>
								<dd class="meta-list__value">
									<?php if ($isUsed): ?>
										<ul class="usage-list">
											<?php foreach ($usages as $usage): ?>
												<li class="usage-list__item">
													<span class="usage-list__label"><?= e($usage['label']) ?></span>
													<?php if ($usage['url'] !== ''): ?>
														<a class="usage-list__link" href="<?= e($usage['url']) ?>"><?= e($usage['title']) ?></a>
													<?php else: ?>
														<?= e($usage['title']) ?>
													<?php endif; ?>
												</li>
											<?php endforeach; ?>
										</ul>
									<?php else: ?>
										<span class="status status--unused">Не используется</span>
									<?php endif; ?>
								</dd>
							</div>
						</dl>

						<div class="file-card__danger">
							<form class="inline-form" method="post" action="<?= HOST ?>admin/files/<?= (int)$file['id'] ?>/delete"
								data-confirm="Удалить файл «<?= e($fileName) ?>» и все его версии с диска?">
								<?= csrfField() ?>
								<button class="btn btn--danger" type="submit" <?= $isUsed ? 'disabled aria-describedby="file-delete-note"' : '' ?>>Удалить файл</button>
							</form>
							<?php if ($isUsed): ?>
								<p class="file-card__note" id="file-delete-note">
									Файл используется, удалить его нельзя. Сначала уберите его из
									<?= count($usages) > 1 ? 'мест, перечисленных выше' : 'записи выше' ?>.
								</p>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<h2 class="file-card__subtitle">Версии</h2>

				<?php if (empty($variants)): ?>
					<p class="file-card__note">У файла нет нарезанных версий.</p>
				<?php else: ?>
					<div class="table-scroll">
						<table class="table file-table">
							<thead>
								<tr>
									<th>Версия</th>
									<th>Размер</th>
									<th class="file-table__col-num">Вес</th>
									<th>Файл</th>
									<th class="table__col-actions"><span class="visually-hidden">Действия</span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($variants as $variant): ?>
									<tr>
										<td class="file-table__nowrap">
											<span class="file-table__strong"><?= e($variant['name']) ?></span>
											<span class="data">@<?= (int)$variant['density'] ?>x</span>
										</td>
										<td class="file-table__nowrap"><span class="data"><?= (int)$variant['width'] ?>×<?= (int)$variant['height'] ?></span></td>
										<td class="file-table__col-num file-table__nowrap">
											<?php if ($variant['bytes'] !== null): ?>
												<span class="data"><?= e(formatFileSize($variant['bytes'])) ?></span>
											<?php else: ?>
												<span class="status status--missing">Нет на диске</span>
											<?php endif; ?>
										</td>
										<td class="file-table__path"><span class="data"><?= e($variant['path']) ?></span></td>
										<td class="table__actions">
											<?php if ($variant['bytes'] !== null): ?>
												<a class="btn btn--ghost" href="<?= e($variant['url']) ?>" target="_blank" rel="noopener">Открыть</a>
												<button class="btn btn--ghost" type="button" data-copy-link="<?= e($variant['url']) ?>" aria-live="polite">Копировать ссылку</button>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
