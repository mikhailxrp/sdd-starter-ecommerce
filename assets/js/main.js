/*
Точка входа. Здесь только импорты модулей и их вызов.
Никакой логики в этом файле быть не должно.

Каждый модуль:
— лежит отдельным файлом в modules/;
— экспортирует одну init-функцию;
— сам проверяет, есть ли его элементы на странице, и молча выходит, если нет.
*/

import { initThemeToggle } from './modules/theme-toggle.js';
import { initConfirmSubmit } from './modules/confirm-submit.js';
import { initPasswordToggle } from './modules/password-toggle.js';
import { initCopyLink } from './modules/copy-link.js';
import { initSmtpForm } from './modules/smtp-form.js';
import { initNavCurrent } from './modules/nav-current.js';

initThemeToggle();
initConfirmSubmit();
initPasswordToggle();
initCopyLink();
initSmtpForm();
initNavCurrent();
