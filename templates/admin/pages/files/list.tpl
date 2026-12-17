<?php
$pageTitle = 'Файлы — ' . APP_NAME;

$hasFilters = $filters['module'] !== '' || $filters['usage'] !== '' || $filters['search'] !== '';
$unusedCount = (int)$summary['unused_count'];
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
						<h1 class="section__title">Файлы</h1>
						<?php if ((int)$summary['total_count'] > 0): ?>
							<p class="section__meta">
								<span class="data"><?= (int)$summary['total_count'] ?></span>
								<?= pluralRu((int)$summary['total_count'], 'файл', 'файла', 'файлов') ?> ·
								<span class="data"><?= e(formatFileSize((int)$summary['total_bytes'])) ?></span> на диске
								<?php if ($unusedCount > 0): ?>
									· не используется <span class="data"><?= $unusedCount ?></span>,
									<span class="data"><?= e(formatFileSize((int)$summary['unused_bytes'])) ?></span>
								<?php else: ?>
									· все используются
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</div>

					<div class="file-toolbar">
						<a class="btn btn--ghost" href="<?= HOST ?>admin/files/check">Проверить целостность</a>
						<?php if ($unusedCount > 0): ?>
							<form class="inline-form" method="post" action="<?= HOST ?>admin/files/delete-unused"
								data-confirm="Удалить <?= $unusedCount ?> <?= pluralRu($unusedCount, 'неиспользуемый файл', 'неиспользуемых файла', 'неиспользуемых файлов') ?>? Файлы удалятся с диска без возможности восстановить.">
								<?= csrfField() ?>
								<button class="btn btn--danger" type="submit">Удалить неиспользуемые (<?= $unusedCount ?>)</button>
							</form>
						<?php endif; ?>
					</div>
				</div>

				<?php if ((int)$summary['total_count'] === 0): ?>
					<div class="empty-state">
						<p class="empty-state__text">
							Здесь появятся все загруженные файлы проекта. Отдельно файлы не загружаются —
							они приходят из форм разделов, например обложка записи в блоге.
						</p>
						<div class="empty-state__action">
							<a class="btn btn--primary" href="<?= HOST ?>admin/blog/create">Добавить запись с обложкой</a>
						</div>
					</div>
				<?php else: ?>
					<form class="file-filter" method="get" action="<?= HOST ?>admin/files" role="search">
						<div class="file-filter__field file-filter__field--search">
							<label class="form__label" for="files-q">Имя файла</label>
							<input class="input" type="search" id="files-q" name="q" maxlength="100"
								value="<?= e($filters['search']) ?>" placeholder="Часть исходного имени">
						</div>

						<div class="file-filter__field">
							<label class="form__label" for="files-module">Модуль</label>
							<span class="select">
								<select class="input" id="files-module" name="module">
									<option value="">Все</option>
									<?php foreach ($modules as $module): ?>
										<option value="<?= e($module) ?>" <?= $filters['module'] === $module ? 'selected' : '' ?>><?= e($module) ?></option>
									<?php endforeach; ?>
								</select>
							</span>
						</div>

						<div class="file-filter__field">
							<label class="form__label" for="files-usage">Использование</label>
							<span class="select">
								<select class="input" id="files-usage" name="usage">
									<option value="">Любое</option>
									<option value="used" <?= $filters['usage'] === 'used' ? 'selected' : '' ?>>Используется</option>
									<option value="unused" <?= $filters['usage'] === 'unused' ? 'selected' : '' ?>>Не используется</option>
								</select>
							</span>
						</div>

						<div class="file-filter__actions">
							<button class="btn btn--ghost" type="submit">Показать</button>
							<?php if ($hasFilters): ?>
								<a class="form__link" href="<?= HOST ?>admin/files">Сбросить</a>
							<?php endif; ?>
						</div>
					</form>

					<?php if ($hasFilters): ?>
						<p class="file-filter__result">
							Найдено <span class="data"><?= (int)$totalFound ?></span>
							<?= pluralRu((int)$totalFound, 'файл', 'файла', 'файлов') ?>
						</p>
					<?php endif; ?>

					<?php if (empty($files)): ?>
						<div class="empty-state">
							<p class="empty-state__text">Под эти условия не подошёл ни один файл.</p>
							<div class="empty-state__action">
								<a class="btn btn--ghost" href="<?= HOST ?>admin/files">Показать все файлы</a>
							</div>
						</div>
					<?php else: ?>
						<div class="table-scroll">
							<table class="table file-table">
								<thead>
									<tr>
										<th class="file-table__col-thumb"><span class="visually-hidden">Превью</span></th>
										<th>Файл</th>
										<th>Загружен</th>
										<th class="file-table__col-num">На диске</th>
										<th>Где используется</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($files as $file): ?>
										<tr>
											<td class="file-table__thumb">
												<?php
												$thumbPreview = $file['preview'];
												$thumbMime    = $file['mime_type'];
												$thumbSizes   = '64px';
												$thumbClass   = '';
												include ROOT . 'templates/admin/components/file-thumb.tpl';
												?>
											</td>
											<td class="file-table__name">
												<a class="file-table__link" href="<?= HOST ?>admin/files/<?= (int)$file['id'] ?>">
													<?= e($file['original_name'] !== '' ? $file['original_name'] : 'Файл #' . (int)$file['id']) ?>
												</a>
												<span class="file-table__sub data"><?= e($file['module']) ?><?= $file['preset'] !== '' ? ' / ' . e($file['preset']) : '' ?></span>
											</td>
											<td class="file-table__nowrap">
												<span class="data"><?= e(formatUtcDateTime($file['created_at'])) ?></span>
												<span class="file-table__sub"><?= ($file['uploader_email'] ?? '') !== '' ? e($file['uploader_email']) : 'автор неизвестен' ?></span>
											</td>
											<td class="file-table__col-num file-table__nowrap">
												<span class="data"><?= e(formatFileSize((int)$file['stored_bytes'])) ?></span>
											</td>
											<td class="file-table__usages">
												<?php if (!empty($file['usages'])): ?>
													<span class="status status--used"><?= e($file['usages'][0]['label']) ?></span>
													<span class="file-table__sub">
														<?php if ($file['usages'][0]['url'] !== ''): ?>
															<a class="file-table__usage" href="<?= e($file['usages'][0]['url']) ?>"><?= e($file['usages'][0]['title']) ?></a>
														<?php else: ?>
															<?= e($file['usages'][0]['title']) ?>
														<?php endif; ?>
														<?php if (count($file['usages']) > 1): ?>
															и ещё <?= count($file['usages']) - 1 ?>
														<?php endif; ?>
													</span>
												<?php else: ?>
													<span class="status status--unused">Не используется</span>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>

						<?php
						$paginationPage  = $page;
						$paginationCount = $pageCount;
						$paginationBase  = 'admin/files';
						$paginationQuery = $query;
						include ROOT . 'templates/admin/components/pagination.tpl';
						?>
					<?php endif; ?>
				<?php endif; ?>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
