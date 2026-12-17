# Error Logger

**Файл:** `app/core/error-logger.php`
**Подключение:** `index.php` — `app_register_error_handlers()` вызывается первым, до любых `require`.

---

## Принципы

- Все ошибки логируются, ничего не игнорируется молча
- Пользователь всегда видит только `500 Internal Server Error` — детали скрыты
- Лог пишется в `storage/logs/errors-YYYY-MM-DD.log` (один файл в день)
- Запись через `FILE_APPEND | LOCK_EX` — защита от конкурентной записи
- Нет внешних зависимостей

---

## Три обработчика

| Обработчик | Что ловит | Действие |
|---|---|---|
| `set_error_handler()` | Warnings, Notices | Логирует, продолжает выполнение |
| `set_error_handler()` | `E_USER_ERROR`, `E_RECOVERABLE_ERROR` | Бросает `ErrorException` → попадает в exception handler |
| `set_exception_handler()` | Uncaught exceptions/errors | Логирует + HTTP 500 + exit |
| `register_shutdown_function()` | Fatal errors (`E_ERROR`, `E_PARSE` и др.) | Логирует + HTTP 500 |

---

## Формат записи в лог

```
[2026-03-25 23:20:25] [Exception] Сообщение об ошибке
  вторая строка многострочного сообщения
  File: /var/www/html/app/controllers/catalog/index.php:19
  Method: GET /catalog
  Trace:
  #0 ...
```

Warnings пишутся без трейса. Exceptions — с трейсом. Запись заканчивается
пустой строкой. Строки многострочного сообщения пишутся с отступом:
новая запись всегда начинается с `[дата]` в начале строки — по этому
признаку журнал разбирает раздел админки.

Тип записи — второй аргумент `app_write_error_log()`. Кроме PHP-типов
(`Fatal Error`, `Exception`, `PHP Warning/Notice`) его задают модули:
`Mail`, `Image`, `Files`, `backup`, `backup-restore`.

---

## Просмотр в админке

Раздел «Ошибки» — `/admin/logs`: дни с записями, записи дня с поиском
и фильтром по важности, одинаковые записи сгруппированы со счётчиком,
файл можно скачать или удалить. Подробно — `.docs/modules/error-logs.md`.
Формат записи выше — общий контракт логгера и раздела: меняешь
`app_write_error_log()` — сверь `parseErrorLogText()`.

---

## Правила использования

- **Не оборачивай всё в try/catch** — система уже логирует автоматически
- **Не выводи детали ошибок пользователю** — exception handler уже возвращает generic 500
- Доступ к `storage/logs/` из браузера закрыт корневым `.htaccess` и `storage/logs/.htaccess` (`Require all denied`); на nginx — правилом конфига

---

## Companion: Email Logger

`app/helpers/mail-logger.php` — логирует каждое исходящее письмо в `storage/mail-log/`.
Ошибки SMTP-отправки пишутся сюда же с типом `[Mail]` (см. `.docs/integrations/smtp.md`).
Подробнее: `.docs/app/mail-logger.md`
