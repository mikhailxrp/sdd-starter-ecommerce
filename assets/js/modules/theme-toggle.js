/*
Переключение светлой и тёмной темы.

Класс .dark-mode живёт на <html> — его синхронно ставит скрипт
в <head> (templates/components/theme-init.tpl) до первой отрисовки.
Здесь только реакция на клик и запись выбора в localStorage.
*/

export function initThemeToggle() {
	const toggle = document.querySelector('[data-theme-toggle]');

	if (!toggle) {
		return;
	}

	toggle.addEventListener('click', () => {
		const isDark = document.documentElement.classList.toggle('dark-mode');

		try {
			localStorage.setItem('theme', isDark ? 'dark' : 'light');
		} catch (error) {
			// Приватный режим — просто не запоминаем выбор.
		}
	});
}
