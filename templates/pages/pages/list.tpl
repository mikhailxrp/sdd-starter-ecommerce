<?php $pageTitle = 'Страницы — ' . APP_NAME; ?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/partials/header.tpl'; ?>

	<main class="page">
		<section class="section">
			<div class="container container--narrow">

				<h1 class="section__title">Страницы</h1>

				<?php if (empty($pages)): ?>
					<div class="empty-state">
						<p class="empty-state__text">Опубликованных страниц пока нет.</p>
						<?php if (isAdmin()): ?>
							<div class="empty-state__action">
								<a class="btn btn--primary" href="<?= HOST ?>admin/pages/create">Создать страницу</a>
							</div>
						<?php endif; ?>
					</div>
				<?php else: ?>
					<ul class="page-list">
						<?php foreach ($pages as $page): ?>
							<li class="page-list__item">
								<a class="page-list__link" href="<?= HOST ?>pages/<?= e($page['slug']) ?>">
									<?= e($page['title']) ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/partials/footer.tpl'; ?>
</body>

</html>
