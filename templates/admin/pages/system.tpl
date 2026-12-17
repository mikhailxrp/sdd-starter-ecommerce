<?php
$pageTitle = 'Сервер — ' . APP_NAME;

$counts = $report['counts'];

// Проблемные строки группы — для счётчика в шапке группы.
$problemCount = static fn(array $rows): int => count(array_filter(
	$rows,
	static fn(array $row): bool => $row['status'] !== 'ok'
));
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

				<div class="section__head">
					<div>
						<h1 class="section__title">Сервер</h1>
						<p class="section__meta">
							<?php if ($counts['fail'] > 0): ?>
								Сайт на этом сервере работает не полностью:
								<span class="data"><?= (int)$counts['fail'] ?></span>
								<?= pluralRu($counts['fail'], 'требование не выполнено', 'требования не выполнены', 'требований не выполнено') ?>.
							<?php elseif ($counts['warn'] > 0): ?>
								Сервер подходит под проект,
								<span class="data"><?= (int)$counts['warn'] ?></span>
								<?= pluralRu($counts['warn'], 'замечание', 'замечания', 'замечаний') ?>.
							<?php else: ?>
								Сервер подходит под проект: всё нужное установлено.
							<?php endif; ?>
						</p>
					</div>
				</div>

				<?php if ($report['error'] !== ''): ?>
					<p class="alert alert--danger"><?= e($report['error']) ?></p>
				<?php endif; ?>

				<section class="check-group" aria-labelledby="system-php">
					<div class="check-group__head">
						<h2 class="check-group__title" id="system-php">PHP</h2>
					</div>
					<p class="check-group__hint">
						Сайт обслуживает <?= e($report['sapi']) ?>.
						У PHP в консоли бывает свой набор расширений, поэтому верна именно эта страница.
					</p>
					<?php $rows = [$report['php']]; include ROOT . 'templates/admin/components/requirement-table.tpl'; ?>
				</section>

				<section class="check-group" aria-labelledby="system-required">
					<div class="check-group__head">
						<h2 class="check-group__title" id="system-required">Обязательные расширения</h2>
						<span class="check-group__count data<?= $problemCount($report['required']) > 0 ? ' check-group__count--problem' : '' ?>"><?= $problemCount($report['required']) ?></span>
					</div>
					<p class="check-group__hint">Без любого из них часть сайта перестаёт работать. Список — раздел require в composer.json.</p>
					<?php $rows = $report['required']; include ROOT . 'templates/admin/components/requirement-table.tpl'; ?>
				</section>

				<?php if (!empty($report['recommended'])): ?>
					<section class="check-group" aria-labelledby="system-recommended">
						<div class="check-group__head">
							<h2 class="check-group__title" id="system-recommended">Рекомендуемые расширения</h2>
							<span class="check-group__count data<?= $problemCount($report['recommended']) > 0 ? ' check-group__count--problem' : '' ?>"><?= $problemCount($report['recommended']) ?></span>
						</div>
						<p class="check-group__hint">Сайт работает и без них, но хуже. Список — раздел suggest в composer.json.</p>
						<?php $rows = $report['recommended']; include ROOT . 'templates/admin/components/requirement-table.tpl'; ?>
					</section>
				<?php endif; ?>

				<p class="check-group__hint">
					Права на папки, .htaccess и соединение с почтовым сервером проверяет
					<span class="data">server-check.php</span> в корне сайта.
				</p>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
