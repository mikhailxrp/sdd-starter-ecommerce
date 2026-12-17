/*
Форма раздела «Почта» (/admin/smtp). Две вещи, обе — надстройка
над рабочей без JS формой:

1. Выключатель SMTP прячет настройки сервера, пока отправка выключена.
   Без JS поля просто видны всегда.
2. Кнопка готовой настройки подставляет хост, порт и шифрование
   и показывает подсказку по этому серверу. Значения приходят в
   data-smtp-preset — JS не знает ни про Gmail, ни про Mailpit,
   список серверов живёт в config/mail.php.
*/

export function initSmtpForm() {
	const fields = document.querySelector('[data-smtp-fields]');
	const toggle = document.querySelector('[data-smtp-toggle]');

	if (fields && toggle) {
		const syncFields = () => {
			fields.hidden = !toggle.checked;
		};

		toggle.addEventListener('change', syncFields);
		syncFields();
	}

	const buttons = document.querySelectorAll('[data-smtp-preset]');

	if (buttons.length === 0) {
		return;
	}

	const hint = document.querySelector('[data-smtp-preset-hint]');
	const host = document.getElementById('host');
	const port = document.getElementById('port');
	const encryption = document.getElementById('encryption');
	const username = document.getElementById('username');
	const password = document.getElementById('password');

	buttons.forEach((button) => {
		button.addEventListener('click', () => {
			let preset;

			try {
				preset = JSON.parse(button.dataset.smtpPreset);
			} catch {
				return;
			}

			if (host) {
				host.value = preset.host;
			}

			if (port) {
				port.value = preset.port;
			}

			if (encryption) {
				encryption.value = preset.encryption;
			}

			// Сервер без авторизации: логин и пароль очищаются вместе,
			// иначе форма уедет в состояние «логин есть, пароля нет».
			if (preset.clear_auth) {
				if (username) {
					username.value = '';
				}

				if (password) {
					password.value = '';
				}
			}

			if (hint) {
				hint.textContent = preset.hint;
			}

			buttons.forEach((other) => {
				other.setAttribute('aria-pressed', String(other === button));
			});

			// Курсор — в первое незаполненное поле: после выбора сервера
			// осталось дописать ровно его.
			const next = [host, username, password].find((field) => field && field.value === '');

			if (next) {
				next.focus();
			}
		});
	});
}
