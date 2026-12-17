<?php $pageTitle = APP_NAME; ?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/partials/header.tpl'; ?>

	<main class="page">
		<section class="section">
			<div class="container">

				<h1 class="section__title">Последние записи</h1>

				<?php if (empty($posts)): ?>
					<div class="empty-state">
						<p class="empty-state__text">Опубликованных записей пока нет. Как только появится первая, она встанет сюда.</p>
						<?php if (isAdmin()): ?>
							<div class="empty-state__action">
								<a class="btn btn--primary" href="<?= HOST ?>admin/blog/create">Написать запись</a>
							</div>
						<?php endif; ?>
					</div>
				<?php else: ?>
					<ul class="post-list">
						<?php foreach ($posts as $post): ?>
							<li class="post-list__item<?= $post['cover'] ? ' post-list__item--with-cover' : '' ?>">
								<?php if ($post['cover']): ?>
									<?php
									$image         = $post['cover'];
									$imageAlt      = $post['title'];
									$imageClass    = 'post-list__cover';
									$imageSizes    = '(min-width: 700px) 360px, 100vw';
									$imagePriority = false;
									include ROOT . 'templates/components/responsive-image.tpl';
									?>
								<?php endif; ?>
								<div class="post-list__body">
									<a class="post-list__link" href="<?= HOST ?>blog/<?= e($post['slug']) ?>">
										<?= e($post['title']) ?>
									</a>
									<?php if ($post['preview'] !== ''): ?>
										<p class="post-list__excerpt"><?= e($post['preview']) ?></p>
									<?php endif; ?>
								</div>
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
