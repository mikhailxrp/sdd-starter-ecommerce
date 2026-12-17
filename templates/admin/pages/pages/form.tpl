<?php
// Одна форма на создание и на редактирование: отличается только action и заголовок.
$isEdit    = $page !== null;
$pageTitle = ($isEdit ? 'Редактирование страницы' : 'Новая страница') . ' — ' . APP_NAME;
$formAction = $isEdit
	? HOST . 'admin/pages/' . (int)$page['id'] . '/edit'
	: HOST . 'admin/pages/create';
// Адрес показывается только у сохранённой страницы: до сохранения
// псевдоним ещё не закреплён за ней.
$publicUrl = $isEdit ? HOST . 'pages/' . $page['slug'] : '';
?>
<!DOCTYPE html>
<html lang="ru">

<head>
	<?php include ROOT . 'templates/admin/partials/head.tpl'; ?>
</head>

<body>
	<?php include ROOT . 'templates/admin/partials/header.tpl'; ?>

	<main class="page">
		<section class="section">
			<div class="container">
				<h1 class="section__title"><?= $isEdit ? 'Редактирование страницы' : 'Новая страница' ?></h1>

				<?php if ($isEdit): ?>
					<div class="copy-field">
						<label class="form__label" for="public-url">Адрес страницы</label>
						<div class="copy-field__row">
							<input class="input input--mono copy-field__input" type="text" id="public-url"
								value="<?= e($publicUrl) ?>" readonly>
							<button class="btn btn--ghost copy-field__button" type="button"
								data-copy-link="<?= e($publicUrl) ?>" aria-live="polite">Скопировать адрес</button>
						</div>
						<p class="form__hint">Адрес собирается из псевдонима. Поменяете псевдоним — поменяется и он.</p>
					</div>
				<?php endif; ?>

				<form class="form" method="post" action="<?= $formAction ?>" enctype="multipart/form-data">
					<?= csrfField() ?>

					<div class="form__row">
						<label class="form__label" for="title">Заголовок</label>
						<input class="input" type="text" id="title" name="title"
							value="<?= e($input['title']) ?>" required>
						<?php if (isset($errors['title'])): ?>
							<p class="form__error"><?= e($errors['title']) ?></p>
						<?php endif; ?>
					</div>

					<div class="form__row">
						<label class="form__label" for="slug">Псевдоним (slug)</label>
						<input class="input input--mono" type="text" id="slug" name="slug" value="<?= e($input['slug']) ?>">
						<p class="form__hint">Оставьте пустым — сгенерируется из заголовка.</p>
						<?php if (isset($errors['slug'])): ?>
							<p class="form__error"><?= e($errors['slug']) ?></p>
						<?php endif; ?>
					</div>

					<div class="form__row">
						<label class="form__label" for="excerpt">Краткое описание</label>
						<textarea class="input" id="excerpt" name="excerpt" rows="3"><?= e($input['excerpt']) ?></textarea>
					</div>

					<div class="form__row">
						<label class="form__label" for="content">Текст</label>
						<textarea class="input input--mono" id="content" name="content" rows="10"><?= e($input['content']) ?></textarea>
					</div>

					<div class="form__row">
						<label class="form__label" for="cover">Обложка</label>
						<div class="image-field">
							<?php if ($cover): ?>
								<div class="image-field__current">
									<img class="image-field__preview" src="<?= e($cover['src']) ?>" srcset="<?= e($cover['srcset']) ?>"
										sizes="160px" width="<?= (int)$cover['width'] ?>" height="<?= (int)$cover['height'] ?>" alt="Текущая обложка">
									<label class="image-field__remove">
										<input class="image-field__checkbox" type="checkbox" name="cover_remove" value="1">
										Удалить обложку
									</label>
								</div>
							<?php endif; ?>
							<input class="image-field__input<?= isset($errors['cover']) ? ' image-field__input--error' : '' ?>"
								type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp">
						</div>
						<p class="form__hint">
							JPG, PNG или WebP от <?= (int)IMAGE_PRESETS['page_cover']['min_width'] ?>×<?= (int)IMAGE_PRESETS['page_cover']['min_height'] ?> px,
							до <?= e(formatFileSize(IMAGE_MAX_UPLOAD_BYTES)) ?>. Обрезается по центру:
							2:1 на самой странице.<?= $cover ? ' Новый файл заменит текущую обложку.' : '' ?>
						</p>
						<?php if (isset($errors['cover'])): ?>
							<p class="form__error"><?= e($errors['cover']) ?></p>
						<?php elseif ($coverNotice !== ''): ?>
							<p class="form__error"><?= e($coverNotice) ?></p>
						<?php endif; ?>
					</div>

					<div class="form__row">
						<label class="form__label" for="status">Статус</label>
						<span class="select">
							<select class="input" id="status" name="status">
							<option value="draft" <?= $input['status'] === 'draft' ? 'selected' : '' ?>>Черновик</option>
							<option value="published" <?= $input['status'] === 'published' ? 'selected' : '' ?>>Опубликовано</option>
						</select>
						</span>
						<?php if (isset($errors['status'])): ?>
							<p class="form__error"><?= e($errors['status']) ?></p>
						<?php endif; ?>
					</div>

					<div class="form__actions">
						<button class="btn btn--primary" type="submit">Сохранить</button>
						<a class="btn btn--ghost" href="<?= HOST ?>admin/pages">Отмена</a>
					</div>
				</form>
			</div>
		</section>
	</main>

	<?php include ROOT . 'templates/admin/partials/footer.tpl'; ?>
</body>

</html>
