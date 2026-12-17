<?php
// Раздел админки по второму сегменту URL — для подсветки пункта меню.
$adminPath    = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$adminSection = explode('/', $adminPath)[1] ?? '';
$adminSection = $adminSection === '' ? 'blog' : $adminSection;
?>
<header class="site-header">
	<div class="site-header__inner">
		<a class="site-header__logo" href="<?= HOST ?>"><?= e(APP_NAME) ?></a>

		<?php if (isAdmin()): ?>
			<nav class="site-header__nav" aria-label="Разделы админки">
				<a class="site-header__link" href="<?= HOST ?>admin"<?= $adminSection === 'blog' ? ' aria-current="page"' : '' ?>>Записи</a>
				<a class="site-header__link" href="<?= HOST ?>admin/pages"<?= $adminSection === 'pages' ? ' aria-current="page"' : '' ?>>Страницы</a>
				<a class="site-header__link" href="<?= HOST ?>admin/files"<?= $adminSection === 'files' ? ' aria-current="page"' : '' ?>>Файлы</a>
				<a class="site-header__link" href="<?= HOST ?>admin/backups"<?= $adminSection === 'backups' ? ' aria-current="page"' : '' ?>>Копии</a>
				<a class="site-header__link" href="<?= HOST ?>admin/password"<?= $adminSection === 'password' ? ' aria-current="page"' : '' ?>>Пароль</a>
				<a class="site-header__link" href="<?= HOST ?>admin/email"<?= $adminSection === 'email' ? ' aria-current="page"' : '' ?>>Email</a>
				<a class="site-header__link" href="<?= HOST ?>admin/smtp"<?= $adminSection === 'smtp' ? ' aria-current="page"' : '' ?>>Почта</a>
				<a class="site-header__link" href="<?= HOST ?>admin/system"<?= $adminSection === 'system' ? ' aria-current="page"' : '' ?>>Сервер</a>
				<a class="site-header__link" href="<?= HOST ?>admin/logs"<?= $adminSection === 'logs' ? ' aria-current="page"' : '' ?>>Ошибки</a>
			</nav>
		<?php endif; ?>

		<div class="site-header__actions">
			<?php if (isLoggedIn()): ?>
				<span class="site-header__user"><?= e(currentUserEmail()) ?></span>
				<form class="inline-form" method="post" action="<?= HOST ?>logout">
					<?= csrfField() ?>
					<button class="btn btn--ghost btn--sm" type="submit">Выйти</button>
				</form>
			<?php endif; ?>

			<button class="theme-toggle" type="button" data-theme-toggle aria-label="Сменить тему">
				<svg class="theme-toggle__icon theme-toggle__icon--moon" viewBox="0 0 24 24" aria-hidden="true">
					<path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5Z" />
				</svg>
				<svg class="theme-toggle__icon theme-toggle__icon--sun" viewBox="0 0 24 24" aria-hidden="true">
					<circle cx="12" cy="12" r="4" />
					<path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
				</svg>
			</button>
		</div>
	</div>
</header>
