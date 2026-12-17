<script>
	// Тема ставится синхронно на <html> до первой отрисовки —
	// иначе при переходе между страницами мелькает светлый фон.
	(function () {
		try {
			var stored = localStorage.getItem('theme');
			var dark = stored !== null
				? stored === 'dark'
				: window.matchMedia('(prefers-color-scheme: dark)').matches;
			if (dark) document.documentElement.classList.add('dark-mode');
		} catch (e) {}
	})();
</script>
