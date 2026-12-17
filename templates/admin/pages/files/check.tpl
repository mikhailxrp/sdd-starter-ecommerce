<?php
$pageTitle = 'Проверка файлов — ' . APP_NAME;

$problemCount = count($missingRecords) + count($orphanUploads) + count($brokenReferences);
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

				<a class="back-link" href="<?= HOST ?>admin/files">Все файлы</a>

				<div class="section__head">
					<div>
						<h1 class="section__title">Проверка файлов</h1>
						<p class="section__meta">
							<?php if ($problemCount === 0): ?>
								Расхождений нет: записи, папка загрузок и ссылки совпадают.
							<?php else: ?>
								<span class="data"><?= $problemCount ?></span>
								<?= pluralRu($problemCount, 'расхождение', 'расхождения', 'расхождений') ?>.
								Сама проверка ничего не меняет — каждое исправляется своей кнопкой.
							<?php endif; ?>
						</p>
					</div>
				</div>

				<section class="check-group" aria-labelledby="check-missing">
					<div class="check-group__head">
						<h2 class="check-group__title" id="check-missing">Записи без файлов на диске</h2>
						<span class="check-group__count data<?= count($missingRecords) > 0 ? ' check-group__count--problem' : '' ?>"><?= count($missingRecords) ?></span>
					</div>
					<p class="check-group__hint">Запись в таблице files есть, а версий в папке загрузок нет — картинка на сайте не откроется.</p>

					<?php if (!empty($missingRecords)): ?>
						<div class="table-scroll">
							<table class="table file-table">
								<thead>
									<tr>
										<th>Файл</th>
										<th>Нет на диске</th>
										<th class="table__col-actions"><span class="visually-hidden">Действия</span></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($missingRecords as $record): ?>
										<tr>
											<td class="file-table__name">
												<a class="file-table__link" href="<?= HOST ?>admin/files/<?= (int)$record['id'] ?>">
													<?= e($record['original_name'] !== '' ? $record['original_name'] : 'Файл #' . (int)$record['id']) ?>
												</a>
												<span class="file-table__sub data">#<?= (int)$record['id'] ?> · <?= e($record['module']) ?></span>
											</td>
											<td class="file-table__path">
												<?php foreach ($record['missing'] as $path): ?>
													<span class="file-table__sub data"><?= e($path) ?></span>
												<?php endforeach; ?>
											</td>
											<td class="table__actions">
												<?php if (!empty($record['usages'])): ?>
													<span class="file-table__sub">Используется: <?= e($record['usages'][0]['label']) ?></span>
												<?php else: ?>
													<form class="inline-form" method="post" action="<?= HOST ?>admin/files/<?= (int)$record['id'] ?>/delete"
														data-confirm="Удалить запись о файле и оставшиеся версии?">
														<?= csrfField() ?>
														<input type="hidden" name="back" value="check">
														<button class="btn btn--danger" type="submit">Удалить запись</button>
													</form>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</section>

				<section class="check-group" aria-labelledby="check-orphans">
					<div class="check-group__head">
						<h2 class="check-group__title" id="check-orphans">Файлы на диске без записи</h2>
						<span class="check-group__count data<?= count($orphanUploads) > 0 ? ' check-group__count--problem' : '' ?>"><?= count($orphanUploads) ?></span>
					</div>
					<p class="check-group__hint">Файл лежит в папке загрузок, но ни одна запись files о нём не знает — он только занимает место.</p>

					<?php if (!empty($orphanUploads)): ?>
						<div class="file-toolbar check-group__actions">
							<a class="btn btn--ghost" href="<?= HOST ?>admin/files/check/download-orphans">Скачать все архивом (<?= count($orphanUploads) ?>)</a>
							<form class="inline-form" method="post" action="<?= HOST ?>admin/files/check/delete-all-orphans"
								data-confirm="Удалить <?= count($orphanUploads) ?> <?= pluralRu(count($orphanUploads), 'файл', 'файла', 'файлов') ?> с диска? Восстановить их будет нельзя — сначала скачайте архив.">
								<?= csrfField() ?>
								<button class="btn btn--danger" type="submit">Удалить все с диска (<?= count($orphanUploads) ?>)</button>
							</form>
						</div>

						<div class="table-scroll">
							<table class="table file-table">
								<thead>
									<tr>
										<th>Путь</th>
										<th class="file-table__col-num">Вес</th>
										<th class="table__col-actions"><span class="visually-hidden">Действия</span></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($orphanUploads as $orphan): ?>
										<tr>
											<td class="file-table__path">
												<a class="file-table__link data" href="<?= e($orphan['url']) ?>" target="_blank" rel="noopener"><?= e($orphan['path']) ?></a>
											</td>
											<td class="file-table__col-num file-table__nowrap"><span class="data"><?= e(formatFileSize($orphan['bytes'])) ?></span></td>
											<td class="table__actions">
												<form class="inline-form" method="post" action="<?= HOST ?>admin/files/check/delete-orphan"
													data-confirm="Удалить файл с диска?">
													<?= csrfField() ?>
													<input type="hidden" name="path" value="<?= e($orphan['path']) ?>">
													<button class="btn btn--danger" type="submit">Удалить с диска</button>
												</form>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</section>

				<section class="check-group" aria-labelledby="check-broken">
					<div class="check-group__head">
						<h2 class="check-group__title" id="check-broken">Ссылки на несуществующие файлы</h2>
						<span class="check-group__count data<?= count($brokenReferences) > 0 ? ' check-group__count--problem' : '' ?>"><?= count($brokenReferences) ?></span>
					</div>
					<p class="check-group__hint">Сущность ссылается на ID файла, которого нет в таблице files.</p>

					<?php if (!empty($brokenReferences)): ?>
						<div class="table-scroll">
							<table class="table file-table">
								<thead>
									<tr>
										<th>Где</th>
										<th>ID файла</th>
										<th class="table__col-actions"><span class="visually-hidden">Действия</span></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($brokenReferences as $broken): ?>
										<tr>
											<td class="file-table__name">
												<?php if ($broken['url'] !== ''): ?>
													<a class="file-table__link" href="<?= e($broken['url']) ?>"><?= e($broken['title']) ?></a>
												<?php else: ?>
													<?= e($broken['title']) ?>
												<?php endif; ?>
												<span class="file-table__sub"><?= e($broken['label']) ?></span>
											</td>
											<td class="file-table__nowrap"><span class="data">#<?= (int)$broken['file_id'] ?></span></td>
											<td class="table__actions">
												<form class="inline-form" method="post" action="<?= HOST ?>admin/files/check/clear-reference"
													data-confirm="Убрать ссылку на несуществующий файл?">
													<?= csrfField() ?>
													<input type="hidden" name="reference" value="<?= (int)$broken['reference'] ?>">
													<input type="hidden" name="entity_id" value="<?= (int)$broken['entity_id'] ?>">
													<input type="hidden" name="file_id" value="<?= (int)$broken['file_id'] ?>">
													<button class="btn btn--danger" type="submit">Убрать ссылку</button>
												</form>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</section>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
