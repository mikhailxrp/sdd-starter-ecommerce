<?php
/*
Картинка из набора версий сервиса images.php (getImageVariant()).
Браузер сам выбирает файл 1x или 2x по srcset, sizes и плотности экрана.

Перед include задаются:
    $image         — ['src', 'srcset', 'width', 'height'] из getImageVariant()
    $imageAlt      — alt
    $imageClass    — BEM-класс картинки
    $imageSizes    — ширина, которую картинка занимает в вёрстке (атрибут sizes)
    $imagePriority — true для картинки в первом экране: грузится сразу и первой
*/
?>
<img class="<?= e($imageClass) ?>"
	src="<?= e($image['src']) ?>"
	srcset="<?= e($image['srcset']) ?>"
	sizes="<?= e($imageSizes) ?>"
	width="<?= (int)$image['width'] ?>"
	height="<?= (int)$image['height'] ?>"
	alt="<?= e($imageAlt) ?>"
	<?= ($imagePriority ?? false) ? 'fetchpriority="high"' : 'loading="lazy"' ?>
	decoding="async">
