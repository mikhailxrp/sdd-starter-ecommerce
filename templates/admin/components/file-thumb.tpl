<?php
/*
Превью файла в менеджере. Картинка — если у файла есть версии,
иначе иконка документа с типом из MIME (pdf, docx…).

$thumbPreview — из getFilePreviewImage() или null
$thumbMime    — files.mime_type
$thumbSizes   — атрибут sizes под ширину превью в вёрстке
$thumbClass   — модификатор размера: 'file-thumb--lg' или ''
$thumbEager   — true: картинка в первом экране, грузится сразу, без lazy
*/
$thumbLoading = !empty($thumbEager) ? 'eager' : 'lazy';
$thumbType = strtoupper((string)preg_replace('/^.*[\/.+-]/', '', (string)$thumbMime));
?>
<?php if ($thumbPreview !== null): ?>
	<img class="file-thumb <?= e($thumbClass) ?>" src="<?= e($thumbPreview['src']) ?>" srcset="<?= e($thumbPreview['srcset']) ?>"
		sizes="<?= e($thumbSizes) ?>" width="<?= (int)$thumbPreview['width'] ?>" height="<?= (int)$thumbPreview['height'] ?>"
		alt="" loading="<?= $thumbLoading ?>" decoding="async">
<?php else: ?>
	<span class="file-thumb file-thumb--doc <?= e($thumbClass) ?>" aria-hidden="true">
		<svg class="file-thumb__icon" viewBox="0 0 24 24">
			<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" />
			<path d="M14 3v5h5" />
		</svg>
		<span class="file-thumb__type"><?= e(mb_substr($thumbType, 0, 5)) ?></span>
	</span>
<?php endif; ?>
