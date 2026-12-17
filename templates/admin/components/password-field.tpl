<?php
/*
Поле пароля с кнопкой «показать». Перед include задаются:
$fieldId, $fieldLabel, $fieldAutocomplete, $fieldError (string|null),
$fieldHint (string|null). name совпадает с id.
$fieldRequired — необязательный, по умолчанию поле обязательное;
false для формы, где пустой пароль означает «оставить прежний».
Без JS кнопка скрыта, поле работает как обычное.
*/
$fieldRequired = $fieldRequired ?? true;
$fieldDescribedBy = trim(($fieldHint !== null ? $fieldId . '-hint ' : '') . ($fieldError !== null ? $fieldId . '-error' : ''));
?>
<div class="form__row">
	<label class="form__label" for="<?= e($fieldId) ?>"><?= e($fieldLabel) ?></label>
	<div class="password-field">
		<input class="input password-field__input<?= $fieldError !== null ? ' input--error' : '' ?>" type="password"
			id="<?= e($fieldId) ?>" name="<?= e($fieldId) ?>" autocomplete="<?= e($fieldAutocomplete) ?>"
			<?= $fieldRequired ? 'required' : '' ?>
			<?= $fieldDescribedBy !== '' ? 'aria-describedby="' . e($fieldDescribedBy) . '"' : '' ?>
			<?= $fieldError !== null ? 'aria-invalid="true"' : '' ?>>
		<button class="password-field__toggle" type="button" data-password-toggle="<?= e($fieldId) ?>"
			aria-controls="<?= e($fieldId) ?>" aria-pressed="false" aria-label="Показать пароль" hidden>
			<svg class="password-field__icon password-field__icon--show" viewBox="0 0 24 24" aria-hidden="true">
				<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
				<circle cx="12" cy="12" r="3" />
			</svg>
			<svg class="password-field__icon password-field__icon--hide" viewBox="0 0 24 24" aria-hidden="true">
				<path d="M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.4 17.4 0 0 1-2.7 3.6M6.6 6.6C3.7 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6" />
				<path d="M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18" />
			</svg>
		</button>
	</div>
	<?php if ($fieldHint !== null): ?>
		<p class="form__hint" id="<?= e($fieldId) ?>-hint"><?= e($fieldHint) ?></p>
	<?php endif; ?>
	<?php if ($fieldError !== null): ?>
		<p class="form__error" id="<?= e($fieldId) ?>-error"><?= e($fieldError) ?></p>
	<?php endif; ?>
</div>
