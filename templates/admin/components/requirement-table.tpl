<?php
/*
Таблица требований к серверу: что проверено, состояние, зачем проекту.
Состояние — второй колонкой: на телефоне таблица прокручивается,
и статус должен быть виден без прокрутки.
Ожидает $rows — строки из getServerRequirementsReport()
(name, purpose, status, detail).
*/
$statusLabels = [
	'ok'   => 'В порядке',
	'warn' => 'Есть замечание',
	'fail' => 'Не работает',
];
?>
<div class="table-scroll">
	<table class="table requirement-table">
		<thead>
			<tr>
				<th class="requirement-table__col-name">Модуль</th>
				<th class="requirement-table__col-state">Состояние</th>
				<th>Зачем проекту</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $row): ?>
				<tr>
					<td class="requirement-table__name"><span class="data"><?= e($row['name']) ?></span></td>
					<td class="requirement-table__state">
						<span class="status status--<?= e($row['status']) ?>"><?= e($statusLabels[$row['status']]) ?></span>
						<?php if ($row['detail'] !== ''): ?>
							<span class="requirement-table__detail"><?= e($row['detail']) ?></span>
						<?php endif; ?>
					</td>
					<td class="requirement-table__purpose"><?= e($row['purpose']) ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
