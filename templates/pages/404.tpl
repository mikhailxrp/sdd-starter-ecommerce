<?php $pageTitle = '404 — страница не найдена — ' . APP_NAME; ?>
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
				<h1 class="section__title">Такой страницы нет</h1>
				<p>Ссылка устарела или страница была перемещена. Проверьте адрес или начните с главной.</p>
				<div class="actions">
					<a class="btn btn--primary" href="<?= HOST ?>">На главную</a>
				</div>
			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/partials/footer.tpl'; ?>
</body>

</html>
