/*
Копирование ссылки в буфер обмена.

Разметка:
    <button type="button" data-copy-link="https://…">Копировать ссылку</button>

После копирования подпись кнопки на две секунды меняется на «Скопировано».
Clipboard API работает только на HTTPS и localhost — иначе ссылка
копируется через скрытое поле и execCommand.
*/

const RESET_DELAY = 2000;

export function initCopyLink() {
	const buttons = document.querySelectorAll('[data-copy-link]');

	if (buttons.length === 0) {
		return;
	}

	buttons.forEach((button) => {
		const label = button.textContent;

		button.addEventListener('click', async () => {
			const isCopied = await copyText(button.dataset.copyLink);

			button.textContent = isCopied ? 'Скопировано' : 'Не удалось скопировать';
			window.setTimeout(() => {
				button.textContent = label;
			}, RESET_DELAY);
		});
	});
}

async function copyText(text) {
	if (navigator.clipboard && window.isSecureContext) {
		try {
			await navigator.clipboard.writeText(text);
			return true;
		} catch {
			// Браузер отказал в доступе — пробуем запасной способ.
		}
	}

	const field = document.createElement('textarea');
	field.value = text;
	field.setAttribute('readonly', '');
	field.className = 'visually-hidden';
	document.body.append(field);
	field.select();

	const isCopied = document.execCommand('copy');
	field.remove();

	return isCopied;
}
