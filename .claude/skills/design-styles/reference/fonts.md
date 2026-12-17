# Подбор и установка гарнитур

## Индекс

`data/font-index.json` — 3076 гарнитур Google Fonts, по 36 метрик формы
на каждую: ширина знака, высота строчных, толщина штриха, контраст,
наличие засечек, доля округлых форм, плотность, вертикальный профиль.
Метрики сняты по трём образцам и закодированы base36.

Это индекс **визуального сходства**, а не список названий. По нему можно
спросить «что похоже на эту гарнитуру» и «что на неё непохоже» —
руками такой ответ не получить.

```bash
S=.claude/skills/design-styles/scripts/fontfind.py

python3 $S list serif --limit 40            # перечислить категорию
python3 $S like "Inter" --no-family         # чем заменить примелькавшееся
python3 $S like "Georgia" --category serif  # родственная форма
python3 $S unlike "Inter" --category sans   # уйти как можно дальше
python3 $S info "Space Grotesk"             # метрики одной гарнитуры
```

Категории: `sans` (1447), `serif` (628), `display` (586),
`handwriting` (306), `mono` (109).

Флаг `--no-family` убирает варианты того же семейства. Без него запрос
про IBM Plex Sans вернёт IBM Plex Sans KR, Thai и Devanagari — формально
это ближайшие соседи, но заменой они не являются.

## Гарнитуры, которые стоит проверить дважды

Эти встречаются в сгенерированных макетах настолько часто, что сами
по себе стали признаком генерации:

Inter · Roboto · Open Sans · Lato · Montserrat · Poppins · DM Sans ·
Plus Jakarta Sans · Outfit · Instrument Sans · Space Grotesk ·
Space Mono · Playfair Display · Cormorant · Fraunces · Lora · Crimson ·
Newsreader · Syne

Запрета нет: у каждой есть задачи, где она правильна. Но выбор любой
из них должен опираться на причину, которой не удовлетворяет другая
гарнитура. «Технологии — значит моноширинный», «книги — значит серифная»,
«современно — значит Inter» причинами не являются: это ассоциации,
ради разрыва которых список и составлен.

Практический ход: взять гарнитуру из списка как отправную точку
и попросить замену.

```bash
python3 $S like "Poppins" --no-family --category sans --limit 15
```

## Установка: только локально

CDN в проекте запрещён — файлы шрифтов лежат в репозитории.

**1. Скачать `woff2`.** Fontsource раздаёт готовые сабсеты по стабильным
адресам:

```
https://cdn.jsdelivr.net/npm/@fontsource/<семейство>@5/files/<семейство>-<сабсет>-<вес>-normal.woff2
```

Семейство — в нижнем регистре через дефис (`ibm-plex-sans`, `space-grotesk`).
Сабсеты: `latin`, `latin-ext`, `cyrillic`, `cyrillic-ext`.

```bash
mkdir -p assets/fonts && cd assets/fonts
for w in 400 500 600; do
  for sub in latin cyrillic; do
    curl -sfL -O "https://cdn.jsdelivr.net/npm/@fontsource/ibm-plex-sans@5/files/ibm-plex-sans-${sub}-${w}-normal.woff2"
  done
done
```

**Проверить кириллицу до выбора.** Многие гарнитуры её не содержат,
и это выясняется уже после вёрстки. Если файл `-cyrillic-` не скачался —
гарнитура для русского текста не годится.

**2. Подключить.** Отдельный файл `assets/css/base/fonts.css`, первым
импортом в `main.css` — до `vars.css`.

```css
@font-face {
	font-family: "IBM Plex Sans";
	font-style: normal;
	font-weight: 400;
	font-display: swap;
	src: url("../../fonts/ibm-plex-sans-latin-400-normal.woff2") format("woff2");
	unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6,
		U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+2074, U+20AC,
		U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
}

@font-face {
	font-family: "IBM Plex Sans";
	font-style: normal;
	font-weight: 400;
	font-display: swap;
	src: url("../../fonts/ibm-plex-sans-cyrillic-400-normal.woff2") format("woff2");
	unicode-range: U+0301, U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116;
}
```

Разделение по `unicode-range` обязательно: без него браузер тянет оба
файла на любой странице. С ним кириллический файл не загружается там,
где кириллицы нет.

**3. Объявить в токенах.** В `base/vars.css`, с системным запасным стеком:

```css
--font-base: "IBM Plex Sans", -apple-system, BlinkMacSystemFont,
	"Segoe UI", Roboto, Arial, sans-serif;
```

## Сколько весов брать

Три на основную гарнитуру — обычный, средний, полужирный. Больше почти
никогда не нужно, а каждый вес это отдельный файл на каждый сабсет.
Три веса на двух сабсетах — шесть файлов, около 100–120 КБ.

Курсив подключать только если он действительно используется в тексте.
Синтетический наклон браузера в интерфейсе почти не встречается.

## Моноширинный

Отдельная гарнитура нужна, только если в проекте есть данные: числа,
даты, идентификаторы, код, измерения. Тогда — с `font-variant-numeric:
tabular-nums`, чтобы разряды выстраивались в колонку.

Если данных нет, моноширинный не нужен. Он не делает интерфейс
техничнее — он делает его костюмированным.
