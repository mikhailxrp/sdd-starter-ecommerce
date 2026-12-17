<?php
$logTitle  = formatErrorLogDate($log['date']);
$pageTitle = 'Ошибки за ' . $logTitle . ' — ' . APP_NAME;
$logUrl    = HOST . 'admin/logs/' . $log['date'];

$isGrouped  = $filters['view'] === 'grouped';
$hasFilters = $filters['severity'] !== '' || $filters['search'] !== '';

$severityStatus = ['error' => 'status--fail', 'warning' => 'status--warn', 'module' => ''];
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

				<a class="back-link" href="<?= HOST ?>admin/logs">Все дни</a>

				<div class="section__head">
					<div>
						<h1 class="section__title">Ошибки за <?= e($logTitle) ?></h1>
						<p class="section__meta">
							<span class="data"><?= (int)$totalEntries ?></span>
							<?= pluralRu((int)$totalEntries, 'запись', 'записи', 'записей') ?>,
							файл <span class="data"><?= e($log['name']) ?></span>,
							<span class="data"><?= e(formatFileSize($log['bytes'])) ?></span>.
						</p>
					</div>

					<div class="log-actions">
						<a class="btn btn--ghost" href="<?= e($logUrl) ?>/download">Скачать файл</a>
						<form class="inline-form" method="post" action="<?= e($logUrl) ?>/delete"
							data-confirm="Удалить журнал за <?= e($logTitle) ?>? Записи пропадут без возможности восстановить.">
							<?= csrfField() ?>
							<button class="btn btn--danger" type="submit">Удалить журнал</button>
						</form>
					</div>
				</div>

				<?php if ($truncated): ?>
					<p class="alert alert--warning">
						Журнал за день больше <?= e(formatFileSize(ERROR_LOG_VIEW_MAX_BYTES)) ?> — здесь только последние записи.
						Полностью — в скачанном файле.
					</p>
				<?php endif; ?>

				<form class="log-filter" method="get" action="<?= e($logUrl) ?>" role="search">
					<div class="log-filter__field">
						<label class="form__label" for="logs-q">Текст</label>
						<input class="input" type="search" id="logs-q" name="q" maxlength="100"
							value="<?= e($filters['search']) ?>" placeholder="Сообщение, файл или адрес">
					</div>

					<div class="log-filter__field">
						<label class="form__label" for="logs-severity">Что показать</label>
						<span class="select">
							<select class="input" id="logs-severity" name="severity">
								<option value="">Все записи</option>
								<?php foreach (ERROR_LOG_SEVERITY_LABELS as $value => $label): ?>
									<option value="<?= e($value) ?>" <?= $filters['severity'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
								<?php endforeach; ?>
							</select>
						</span>
					</div>

					<div class="log-filter__field">
						<label class="form__label" for="logs-view">Порядок</label>
						<span class="select">
							<select class="input" id="logs-view" name="view">
								<option value="grouped">Одинаковые вместе</option>
								<option value="all" <?= $isGrouped ? '' : 'selected' ?>>Каждая по времени</option>
							</select>
						</span>
					</div>

					<div class="log-filter__actions">
						<button class="btn btn--ghost" type="submit">Показать</button>
						<?php if ($hasFilters || !$isGrouped): ?>
							<a class="form__link" href="<?= e($logUrl) ?>">Сбросить</a>
						<?php endif; ?>
					</div>
				</form>

				<?php if ($hasFilters): ?>
					<p class="log-filter__result">
						Найдено <span class="data"><?= (int)$foundEntries ?></span>
						<?= pluralRu((int)$foundEntries, 'запись', 'записи', 'записей') ?>
					</p>
				<?php endif; ?>

				<?php if (empty($items)): ?>
					<div class="empty-state">
						<p class="empty-state__text">
							<?= $hasFilters ? 'Под эти условия не подошла ни одна запись.' : 'В файле нет записей в формате журнала — откройте его целиком кнопкой «Скачать файл».' ?>
						</p>
						<?php if ($hasFilters): ?>
							<div class="empty-state__action">
								<a class="btn btn--ghost" href="<?= e($logUrl) ?>">Показать все записи</a>
							</div>
						<?php endif; ?>
					</div>
				<?php else: ?>
					<ol class="log-list">
						<?php foreach ($items as $item): ?>
							<?php
							$entry = $isGrouped ? $item['entry'] : $item;
							$count = $isGrouped ? (int)$item['count'] : 1;
							$uris  = $isGrouped ? $item['uris'] : array_filter([trim($entry['method'] . ' ' . $entry['uri'])]);
							?>
							<li class="log-entry log-entry--<?= e($entry['severity']) ?>">
								<div class="log-entry__when">
									<?php if ($isGrouped): ?>
										<span class="log-entry__count data"><?= $count ?></span>
										<span class="log-entry__times"><?= pluralRu($count, 'раз', 'раза', 'раз') ?></span>
									<?php else: ?>
										<span class="log-entry__clock data"><?= e(substr($entry['time'], 11)) ?></span>
									<?php endif; ?>
								</div>

								<div class="log-entry__body">
									<p class="log-entry__head">
										<span class="status <?= $severityStatus[$entry['severity']] ?>"><?= e($entry['type_label']) ?></span>
										<?php if ($isGrouped): ?>
											<span class="log-entry__span">
												<?php if ($count > 1): ?>
													с <span class="data"><?= e(substr($item['first'], 11)) ?></span>
													до <span class="data"><?= e(substr($item['last'], 11)) ?></span>
												<?php else: ?>
													в <span class="data"><?= e(substr($item['last'], 11)) ?></span>
												<?php endif; ?>
											</span>
										<?php endif; ?>
									</p>

									<p class="log-entry__message"><?= e($entry['message'] !== '' ? $entry['message'] : 'Без текста') ?></p>

									<dl class="log-entry__facts">
										<?php if ($entry['file_short'] !== ''): ?>
											<div class="log-entry__fact">
												<dt>Файл</dt>
												<dd class="data"><?= e($entry['file_short']) ?><?= $entry['line'] > 0 ? ':' . (int)$entry['line'] : '' ?></dd>
											</div>
										<?php endif; ?>
										<?php if (!empty($uris)): ?>
											<div class="log-entry__fact">
												<dt><?= count($uris) > 1 ? 'Адреса' : 'Адрес' ?></dt>
												<dd>
													<?php foreach ($uris as $uri): ?>
														<span class="log-entry__uri data"><?= e($uri) ?></span>
													<?php endforeach; ?>
												</dd>
											</div>
										<?php endif; ?>
									</dl>

									<?php if ($entry['trace'] !== ''): ?>
										<details class="log-entry__trace">
											<summary class="log-entry__trace-toggle">Цепочка вызовов<?= $isGrouped && $count > 1 ? ' последнего случая' : '' ?></summary>
											<pre class="log-entry__trace-text"><?= e($entry['trace']) ?></pre>
										</details>
									<?php endif; ?>
								</div>
							</li>
						<?php endforeach; ?>
					</ol>

					<?php
					$paginationPage  = $page;
					$paginationCount = $pageCount;
					$paginationBase  = 'admin/logs/' . $log['date'];
					$paginationQuery = $query;
					include ROOT . 'templates/admin/components/pagination.tpl';
					?>
				<?php endif; ?>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
