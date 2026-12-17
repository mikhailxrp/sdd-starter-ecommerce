<?php
$pageTitle = 'Журнал ошибок — ' . APP_NAME;

$logCount = count($logs);

// Подписи счётчиков по важности: [класс статуса, одна, две, пять].
$severityWords = [
	'error'   => ['status--fail', 'ошибка', 'ошибки', 'ошибок'],
	'warning' => ['status--warn', 'предупреждение', 'предупреждения', 'предупреждений'],
	'module'  => ['', 'сообщение модуля', 'сообщения модулей', 'сообщений модулей'],
];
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
						<h1 class="section__title">Журнал ошибок</h1>
						<?php if ($logCount > 0): ?>
							<p class="section__meta">
								<span class="data"><?= $logCount ?></span>
								<?= pluralRu($logCount, 'день', 'дня', 'дней') ?> с записями,
								<span class="data"><?= e(formatFileSize($totalBytes)) ?></span> на диске.
							</p>
						<?php endif; ?>
					</div>

					<?php if ($logCount > 0): ?>
						<form class="inline-form" method="post" action="<?= HOST ?>admin/logs/delete-all"
							data-confirm="Удалить журналы за все <?= $logCount ?> <?= pluralRu($logCount, 'день', 'дня', 'дней') ?>? Записи пропадут без возможности восстановить.">
							<?= csrfField() ?>
							<button class="btn btn--danger" type="submit">Удалить все журналы</button>
						</form>
					<?php endif; ?>
				</div>

				<p class="log-note">
					Посетитель при сбое видит только «Internal Server Error», а подробности — что случилось,
					в каком файле и на каком адресе — попадают сюда. Один журнал на день, по часам сервера.
				</p>

				<?php if ($logCount > 0): ?>
					<div class="table-scroll">
						<table class="table log-table">
							<thead>
								<tr>
									<th>День</th>
									<th>Записи</th>
									<th class="log-table__col-num">Размер</th>
									<th class="table__col-actions"><span class="visually-hidden">Действия</span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($logs as $log): ?>
									<?php $logUrl = HOST . 'admin/logs/' . $log['date']; ?>
									<tr>
										<td class="log-table__main">
											<a class="log-table__date" href="<?= e($logUrl) ?>"><?= e(formatErrorLogDate($log['date'])) ?></a>
											<span class="log-table__sub">
												<?= $log['date'] === $today ? 'сегодня, журнал пополняется' : e(formatErrorLogWeekday($log['date'])) ?>
											</span>
										</td>
										<td>
											<?php if ($log['total'] === 0): ?>
												<span class="log-table__sub">Записей не распознано</span>
											<?php else: ?>
												<ul class="log-table__counts">
													<?php foreach ($severityWords as $severity => [$statusClass, $one, $few, $many]): ?>
														<?php $count = (int)$log['counts'][$severity]; ?>
														<?php if ($count > 0): ?>
															<li class="status <?= $statusClass ?>">
																<span><span class="data"><?= $count ?></span> <?= pluralRu($count, $one, $few, $many) ?></span>
															</li>
														<?php endif; ?>
													<?php endforeach; ?>
												</ul>
											<?php endif; ?>
										</td>
										<td class="log-table__col-num log-table__nowrap"><span class="data"><?= e(formatFileSize($log['bytes'])) ?></span></td>
										<td class="table__actions">
											<a class="btn btn--ghost" href="<?= e($logUrl) ?>">Открыть</a>
											<a class="btn btn--ghost" href="<?= e($logUrl) ?>/download">Скачать</a>
											<form class="inline-form" method="post" action="<?= e($logUrl) ?>/delete"
												data-confirm="Удалить журнал за <?= e(formatErrorLogDate($log['date'])) ?>? Записи пропадут без возможности восстановить.">
												<?= csrfField() ?>
												<button class="btn btn--danger" type="submit">Удалить</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php else: ?>
					<div class="empty-state">
						<p class="empty-state__text">
							Сайт пока работает без ошибок. Если PHP упадёт или модуль не сможет отправить письмо
							или сохранить картинку, запись появится здесь — с файлом, строкой и адресом страницы.
						</p>
					</div>
				<?php endif; ?>

			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
