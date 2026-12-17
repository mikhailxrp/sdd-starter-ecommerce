/*
Подтверждение перед отправкой опасной формы (удаление и т. п.).

Разметка:
    <form method="post" action="..." data-confirm="Удалить запись?">
*/

export function initConfirmSubmit() {
	const forms = document.querySelectorAll('form[data-confirm]');

	if (forms.length === 0) {
		return;
	}

	forms.forEach((form) => {
		form.addEventListener('submit', (event) => {
			if (!window.confirm(form.dataset.confirm)) {
				event.preventDefault();
			}
		});
	});
}
