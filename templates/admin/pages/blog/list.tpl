<?php
$pageTitle = 'Записи — ' . APP_NAME;

// Счётчики для строки состояния раздела — обычная презентационная
// арифметика по уже полученному массиву, без обращений к БД.
$totalCount = count($posts);
$publishedCount = 0;
foreach ($posts as $a) {
	if ($a['status'] === 'published') {
		$publishedCount++;
	}
}
$draftCount = $totalCount - $publishedCount;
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

				<div class="section__head">
					<div>
						<h1 class="section__title">Записи</h1>
						<?php if ($totalCount > 0): ?>
							<p class="section__meta">
								<span class="data"><?= (int)$publishedCount ?></span> опубликовано ·
								<span class="data"><?= (int)$draftCount ?></span> в черновиках
							</p>
						<?php endif; ?>
					</div>
					<a class="btn btn--primary" href="<?= HOST ?>admin/blog/create">Добавить запись</a>
				</div>

				<?php if (empty($posts)): ?>
					<div class="empty-state">
						<p class="empty-state__text">Здесь появятся записи раздела. Пока не создано ни одной.</p>
						<div class="empty-state__action">
							<a class="btn btn--primary" href="<?= HOST ?>admin/blog/create">Добавить первую запись</a>
						</div>
					</div>
				<?php else: ?>
					<div class="table-scroll">
						<table class="table">
							<thead>
								<tr>
									<th>Заголовок</th>
									<th>Статус</th>
									<th class="table__col-actions">Действия</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($posts as $post): ?>
									<tr>
										<td class="table__title"><?= e($post['title']) ?></td>
										<td>
											<?php if ($post['status'] === 'published'): ?>
												<a class="status status--published status--link"
													href="<?= HOST ?>blog/<?= e($post['slug']) ?>"
													target="_blank" rel="noopener">Опубликовано</a>
											<?php else: ?>
												<span class="status status--draft">Черновик</span>
											<?php endif; ?>
										</td>
										<td class="table__actions">
											<a class="btn btn--ghost" href="<?= HOST ?>admin/blog/<?= (int)$post['id'] ?>/edit">Править</a>

											<form class="inline-form" method="post"
												action="<?= HOST ?>admin/blog/<?= (int)$post['id'] ?>/delete"
												data-confirm="Удалить запись?">
												<?= csrfField() ?>
												<button class="btn btn--danger" type="submit">Удалить</button>
											</form>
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
