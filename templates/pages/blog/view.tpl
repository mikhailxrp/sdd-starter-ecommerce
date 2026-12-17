<?php $pageTitle = $post['title'] . ' — ' . APP_NAME; ?>
<?php $pageDescription = $post['excerpt']; ?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/partials/header.tpl'; ?>

	<main class="page">
		<article class="section">
			<div class="container container--narrow">
				<h1 class="section__title"><?= e($post['title']) ?></h1>
				<?php if ($post['excerpt'] !== ''): ?>
					<p class="post__excerpt"><?= e($post['excerpt']) ?></p>
				<?php endif; ?>
				<?php if ($cover): ?>
					<?php
					$image         = $cover;
					$imageAlt      = $post['title'];
					$imageClass    = 'post__cover';
					$imageSizes    = '(min-width: 720px) 656px, 100vw';
					$imagePriority = true;
					include ROOT . 'templates/components/responsive-image.tpl';
					?>
				<?php endif; ?>
				<div class="post__content"><?= nl2br(e($post['content'])) ?></div>
			</div>
		</article>
	</main>

	<?php include ROOT . 'templates/partials/footer.tpl'; ?>
</body>

</html>
