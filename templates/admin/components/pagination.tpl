<?php
/*
Пагинация списка админки. Ссылки сохраняют текущие GET-фильтры.

$paginationPage  — текущая страница
$paginationCount — всего страниц
$paginationBase  — путь от HOST: 'admin/files'
$paginationQuery — GET-параметры фильтров без page
*/
if ($paginationCount <= 1) {
	return;
}

$paginationUrl = function (int $targetPage) use ($paginationBase, $paginationQuery): string {
	$params = $paginationQuery;

	if ($targetPage > 1) {
		$params['page'] = $targetPage;
	}

	return HOST . $paginationBase . ($params === [] ? '' : '?' . http_build_query($params));
};

// Показываются первая, последняя и по две соседние с текущей; разрывы — многоточием.
$paginationPages = [];

for ($n = 1; $n <= $paginationCount; $n++) {
	if ($n === 1 || $n === $paginationCount || abs($n - $paginationPage) <= 2) {
		$paginationPages[] = $n;
	} elseif (end($paginationPages) !== null) {
		$paginationPages[] = null;
	}
}
?>
<nav class="pagination" aria-label="Страницы">
	<?php if ($paginationPage > 1): ?>
		<a class="pagination__step" href="<?= e($paginationUrl($paginationPage - 1)) ?>" rel="prev">Назад</a>
	<?php endif; ?>

	<ol class="pagination__list">
		<?php foreach ($paginationPages as $n): ?>
			<?php if ($n === null): ?>
				<li class="pagination__gap" aria-hidden="true">…</li>
			<?php elseif ($n === $paginationPage): ?>
				<li><span class="pagination__link pagination__link--current" aria-current="page"><?= (int)$n ?></span></li>
			<?php else: ?>
				<li><a class="pagination__link" href="<?= e($paginationUrl($n)) ?>"><?= (int)$n ?></a></li>
			<?php endif; ?>
		<?php endforeach; ?>
	</ol>

	<?php if ($paginationPage < $paginationCount): ?>
		<a class="pagination__step" href="<?= e($paginationUrl($paginationPage + 1)) ?>" rel="next">Дальше</a>
	<?php endif; ?>
</nav>
