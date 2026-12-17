/*
Текущий раздел в навигации шапки — в зоне видимости.

На телефоне ряд разделов прокручивается по горизонтали
(site-header.css), и ссылка текущего раздела может оказаться
за правым краем. При загрузке ряд прокручивается так, чтобы
она была видна. Страница по вертикали не двигается.
*/

export function initNavCurrent() {
	const nav = document.querySelector('.site-header__nav');
	const current = nav?.querySelector('[aria-current="page"]');

	if (!nav || !current || nav.scrollWidth <= nav.clientWidth) {
		return;
	}

	const navRect = nav.getBoundingClientRect();
	const linkRect = current.getBoundingClientRect();
	const overflowRight = linkRect.right - navRect.right;

	if (overflowRight > 0) {
		nav.scrollLeft += overflowRight;
	}
}
