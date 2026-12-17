# Команды и скиллы для Claude Code, Codex и других агентов

Сценарии работы (`/spec-init`, `/phase-execute` и т. д.) и дизайн-скиллы
написаны один раз — для Claude Code. Codex и другие агенты получают их
через тонкие обёртки, которые не пересказывают сценарий, а велят прочитать
и выполнить оригинал. Поэтому логика команды правится в одном месте.

---

## Как устроено

```
CLAUDE.md                     ← правила проекта, общие для всех агентов
AGENTS.md                     ← вход для Codex и др.: «читай CLAUDE.md» + локальный адрес

.claude/
  commands/<имя>.md           ← ОРИГИНАЛ сценария команды (единый источник)
  skills/<имя>/SKILL.md       ← ОРИГИНАЛ дизайн-скилла (с data/, reference/, scripts/)

.agents/skills/
  <команда>/SKILL.md          ← обёртка: «прочитай .claude/commands/<команда>.md и выполни»
  <дизайн-скилл> → ../../.claude/skills/<дизайн-скилл>   ← симлинк на оригинал

.codex/prompts/<команда>.md   ← обёртка для /prompts:<команда> в Codex CLI
                                (ведёт в .agents/skills/<команда>/SKILL.md)
```

Цепочка вызова в Codex:

```
/prompts:spec-init  →  .agents/skills/spec-init/SKILL.md  →  .claude/commands/spec-init.md
        $spec-init  ↗
```

| Где | Что лежит | Правится |
|---|---|---|
| `.claude/commands/` | сценарии команд | **да** — вся логика команды здесь |
| `.claude/skills/` | дизайн-скиллы | **да** — оригиналы |
| `.agents/skills/<команда>/` | обёртки команд | только имя, описание и раздел адаптации |
| `.agents/skills/<дизайн-скилл>` | симлинки | нет — правится оригинал |
| `.codex/prompts/` | обёртки prompts | только имя и описание |
| `AGENTS.md` | вход для агентов | при смене правил входа и локального адреса |

---

## Список команд и скиллов

| Имя | Что делает | Claude Code | Codex |
|---|---|---|---|
| `spec-init` | интервью об идее продукта: overview, backlog, локальный адрес проекта | `/spec-init` | `$spec-init`, `/prompts:spec-init` |
| `design-direction-init` | дизайн-направление: `direction.md` и JSON-токены | `/design-direction-init` | `$design-direction-init`, `/prompts:…` |
| `design-system-init` | HTML-витрина дизайн-системы и CSS/JS по направлению | `/design-system-init` | `$design-system-init`, `/prompts:…` |
| `prototype-init` | HTML-прототипы страниц по дизайн-системе | `/prototype-init` | `$prototype-init`, `/prompts:…` |
| `prototype-map-init` | карта прототипов `.docs/product/prototype-map.md` | `/prototype-map-init` | `$prototype-map-init`, `/prompts:…` |
| `phase-init` | планирование фазы разработки | `/phase-init` | `$phase-init`, `/prompts:…` |
| `task-init` | `TASK.md` через интервью | `/task-init` | `$task-init`, `/prompts:…` |
| `phase-execute` | выполнение фазы целиком с проверкой | `/phase-execute` | `$phase-execute`, `/prompts:…` |
| `phase-report-init` | отчёт о завершённой фазе | `/phase-report-init` | `$phase-report-init`, `/prompts:…` |
| `dev-log-update` | запись итогов сессии в `.docs/dev-log.md` | `/dev-log-update` | `$dev-log-update`, `/prompts:…` |
| `security-audit` | аудит безопасности: отчёт с чек-листом в `.docs/security/`, исправление по нему | `/security-audit` | `$security-audit`, `/prompts:…` |
| `seo-audit` | SEO-аудит публичной части и оптимизация под AI-агентов: отчёт `seo-audit-ГГГГ-ММ-ДД.md` в корне с чек-листом, исправление по нему | `/seo-audit` | `$seo-audit`, `/prompts:…` |
| `deploy-init` | публикация через git push: SSH, репозиторий и хук на сервере, первый деплой | `/deploy-init` | `$deploy-init`, `/prompts:…` |
| `release-template` | подготовка релиза самого шаблона | `/release-template` | **нет обёртки** — см. ниже |
| `frontend-design` | скилл: создание разметки и CSS | вызывается сам / `Skill` | `$frontend-design` |
| `design-styles` | скилл: выбор направления и гарнитур | вызывается сам / `Skill` | `$design-styles` |
| `design-slop` | скилл: чистка вёрстки от следов генерации | вызывается сам / `Skill` | `$design-slop` |

`release-template` запускает только владелец шаблона перед релизом
(удаляет миграции и переписывает сиды), поэтому обёрток для неё нет
намеренно. В Codex её можно выполнить, попросив агента прочитать
и выполнить `.claude/commands/release-template.md`.

---

## Использование

### Claude Code

Ничего настраивать не нужно: `.claude/commands/` и `.claude/skills/`
подхватываются из проекта. Команды — `/имя`, дизайн-скиллы агент вызывает
сам по правилам из `CLAUDE.md` («Скиллы для дизайна»).

### Codex — skills (основной способ)

Codex находит проектные skills в `.agents/skills/` сам, установка не нужна.

- выбрать из списка — `/skills`;
- вызвать по имени — `$spec-init`, `$phase-execute 2` (аргументы — после имени).

`AGENTS.md` Codex читает при каждом запуске; оттуда он идёт в `CLAUDE.md`.

### Codex — prompts (по желанию)

Prompts дают привычный вызов `/prompts:spec-init`. Codex CLI читает их
не из проекта, а из своей папки `~/.codex/prompts/` (или
`$CODEX_HOME/prompts/`), поэтому их нужно один раз установить:

```bash
mkdir -p ~/.codex/prompts
cp .codex/prompts/*.md ~/.codex/prompts/
```

Prompts не привязаны к проекту: каждый лишь велит прочитать
`AGENTS.md`, `CLAUDE.md` и проектный skill **в текущей папке**. Поэтому
одна установка работает для всех проектов на этом шаблоне, а в папке без
адаптеров prompt честно скажет, что ему не на что опереться.

Копия, а не симлинк — чтобы prompts не сломались, если проект, из которого
их ставили, удалят или переименуют. После обновления шаблона, где
менялись `.codex/prompts/`, команду установки повторить.

### Другие агенты

Любой агент, который читает `AGENTS.md`, получает правила проекта.
Если он понимает формат `SKILL.md`, ему доступны `.agents/skills/`; если нет —
достаточно попросить: «прочитай `.agents/skills/phase-execute/SKILL.md`
и выполни».

---

## Как добавить команду

1. **Сценарий** — `.claude/commands/<имя>.md`. Пишется для Claude Code,
   пути — от корня проекта.
2. **Обёртка skill** — `.agents/skills/<имя>/SKILL.md`. Скопировать любую
   существующую обёртку (например, `task-init`) и заменить имя и описание:

   ```markdown
   ---
   name: <имя>
   description: <что делает и когда использовать — одной-двумя фразами>
   ---

   # <имя>

   Проектная версия команды `/<имя>` из Claude Code.

   1. Прочитай `CLAUDE.md` в корне текущего проекта.
   2. Прочитай целиком [исходную команду](../../../.claude/commands/<имя>.md).
   3. Выполни её инструкции с учётом адаптации ниже. …

   ## Адаптация для других агентов
   …общий блок без изменений…
   ```

   `description` — то, по чему Codex решает, подходит ли skill к запросу:
   писать, что команда делает и когда её звать.
3. **Обёртка prompt** — `.codex/prompts/<имя>.md`: копия любой существующей
   с заменой имени в пути к skill и `description`.
4. **Строка в таблице** выше.
5. Если команда регистрирует новый раздел документации — строка
   в таблице «Документация» в `CLAUDE.md`.

Если в другом агенте шаг команды работает иначе (нет нужного инструмента,
песочница не пускает к Docker, другой файл инструкций) — это пишется
отдельным разделом в обёртке skill, а не в оригинале. Пример — раздел
«Блок 3 в Codex и других агентах» в `.agents/skills/spec-init/SKILL.md`.

## Как добавить дизайн-скилл

1. Оригинал — `.claude/skills/<имя>/SKILL.md` и его ресурсы.
2. Симлинк для остальных агентов:

   ```bash
   ln -s ../../.claude/skills/<имя> .agents/skills/<имя>
   ```

3. Строка в таблице выше и, если скилл обязателен в процессе, —
   в «Скиллы для дизайна» в `CLAUDE.md`.

## Как менять

| Что меняется | Где править |
|---|---|
| Шаги, вопросы, формат файлов команды | только `.claude/commands/<имя>.md` |
| Название или описание команды | `.agents/skills/<имя>/SKILL.md` и `.codex/prompts/<имя>.md` |
| Поведение команды в Codex отличается | раздел адаптации в `.agents/skills/<имя>/SKILL.md` |
| Дизайн-скилл | только `.claude/skills/<имя>/` |
| Правила проекта | `CLAUDE.md` (`AGENTS.md` на него ссылается) |
| Локальный адрес проекта | `/spec-init` — обновит `CLAUDE.md` и `AGENTS.md` вместе |

## Проверка, что обёртки на месте

Каждой команде, кроме `release-template`, нужна пара обёрток,
а симлинки дизайн-скиллов должны вести в существующие папки:

```bash
for f in .claude/commands/*.md; do
  n=$(basename "$f" .md)
  [ "$n" = release-template ] && continue
  [ -f ".agents/skills/$n/SKILL.md" ] || echo "нет skill-обёртки: $n"
  [ -f ".codex/prompts/$n.md" ]       || echo "нет prompt-обёртки: $n"
done
for d in .claude/skills/*/; do
  n=$(basename "$d")
  [ -f ".agents/skills/$n/SKILL.md" ] || echo "нет симлинка дизайн-скилла: $n"
done
```

Пустой вывод — всё на месте.

## Windows и симлинки

Дизайн-скиллы в `.agents/skills/` — симлинки. Если репозиторий склонирован
на Windows без поддержки симлинков, они превращаются в текстовые файлы
с путём внутри, и Codex скиллов не видит. Исправление:
`git config core.symlinks true` (нужен режим разработчика Windows
или права администратора) и повторный checkout этих папок — либо
скопировать `.claude/skills/<имя>` в `.agents/skills/<имя>` вручную
и помнить, что правится по-прежнему оригинал.
