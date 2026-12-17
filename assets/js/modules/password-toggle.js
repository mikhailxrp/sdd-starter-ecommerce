/*
Кнопка «показать пароль» у поля пароля.

Разметка — templates/admin/components/password-field.tpl:
    <button data-password-toggle="password" aria-pressed="false" hidden>

Кнопка отрисована скрытой и показывается только здесь:
без JS она бы ничего не делала.
*/

export function initPasswordToggle() {
	const toggles = document.querySelectorAll('[data-password-toggle]');

	if (toggles.length === 0) {
		return;
	}

	toggles.forEach((toggle) => {
		const input = document.getElementById(toggle.dataset.passwordToggle);

		if (!input) {
			return;
		}

		toggle.hidden = false;

		toggle.addEventListener('click', () => {
			const isShown = input.type === 'text';

			input.type = isShown ? 'password' : 'text';
			toggle.setAttribute('aria-pressed', String(!isShown));
			toggle.setAttribute('aria-label', isShown ? 'Показать пароль' : 'Скрыть пароль');
		});
	});
}
