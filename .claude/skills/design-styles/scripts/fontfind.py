#!/usr/bin/env python3
"""
Поиск по индексу гарнитур: data/font-index.json.

Индекс содержит 3076 гарнитур Google Fonts и 36 метрик формы на каждую
(контраст штриха, высота строчных, наличие засечек, плотность, вертикальный
профиль и т. д.). Метрики измерены по трём образцам, закодированы base36
по три символа на значение, "___" — метрика не снята.

Команды:
  list <категория> [--weight N] [--limit N]
      Перечислить гарнитуры категории: sans | serif | display | handwriting | mono

  like <имя> [--limit N] [--category C] [--no-family]
      Найти визуально похожие на заданную. Сравнение — евклидово расстояние
      по нормированным метрикам, поэтому находит родственную форму,
      а не совпадение по названию.

  unlike <имя> [--limit N] [--category C]
      Обратное: самые непохожие. Нужно, когда надо уйти от гарнитуры,
      которая примелькалась.

  info <имя>
      Показать метрики одной гарнитуры.

Примеры:
  python3 fontfind.py list mono --limit 40
  python3 fontfind.py like "IBM Plex Sans" --limit 15
  python3 fontfind.py unlike Inter --category sans --limit 15
"""

import argparse
import json
import math
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
INDEX = os.path.join(HERE, "..", "data", "font-index.json")

CHUNK = 3


def load():
    with open(INDEX, encoding="utf-8") as fh:
        return json.load(fh)


def decode(blob, width):
    """Строка base36 → список float|None по CHUNK символов на значение.

    Замер может отсутствовать целиком (null в индексе) — тогда все оси
    этого замера пустые, и сравнение просто их не учитывает.
    """
    if not blob:
        return [None] * width
    out = []
    for i in range(0, len(blob), CHUNK):
        piece = blob[i:i + CHUNK]
        out.append(None if "_" in piece else float(int(piece, 36)))
    return out


def vector(entry, width):
    """Три замера склеиваются в один вектор признаков."""
    vec = []
    for blob in entry[4:7]:
        vec.extend(decode(blob, width))
    return vec


def normalize(vectors):
    """Приводит каждую ось к 0..1, иначе крупные метрики забивают мелкие."""
    width = len(vectors[0])
    lo = [math.inf] * width
    hi = [-math.inf] * width
    for vec in vectors:
        for i, val in enumerate(vec):
            if val is None:
                continue
            lo[i] = min(lo[i], val)
            hi[i] = max(hi[i], val)
    scaled = []
    for vec in vectors:
        row = []
        for i, val in enumerate(vec):
            if val is None or hi[i] <= lo[i]:
                row.append(None)
            else:
                row.append((val - lo[i]) / (hi[i] - lo[i]))
        scaled.append(row)
    return scaled


def distance(a, b):
    """Евклидово расстояние по осям, снятым у обеих гарнитур."""
    total = 0.0
    used = 0
    for x, y in zip(a, b):
        if x is None or y is None:
            continue
        total += (x - y) ** 2
        used += 1
    if used == 0:
        return math.inf
    # делится на число осей, чтобы гарнитуры с пропусками не выигрывали
    return math.sqrt(total / used)


def find(entries, name):
    needle = name.strip().lower()
    for i, entry in enumerate(entries):
        if entry[0].lower() == needle:
            return i
    matches = [i for i, e in enumerate(entries) if needle in e[0].lower()]
    if len(matches) == 1:
        return matches[0]
    if not matches:
        sys.exit(f"Гарнитура не найдена: {name}")
    names = ", ".join(entries[i][0] for i in matches[:12])
    sys.exit(f"Уточните название. Подходит несколько: {names}")


def label(entry, cats):
    style = "italic" if entry[3] else "normal"
    return f"{entry[0]:<34} {cats[entry[2]]:<11} {entry[1]:>3} {style}"


def main():
    ap = argparse.ArgumentParser(add_help=False)
    ap.add_argument("command", choices=["list", "like", "unlike", "info"])
    ap.add_argument("target", nargs="?", default="")
    ap.add_argument("--limit", type=int, default=25)
    ap.add_argument("--weight", type=int)
    ap.add_argument("--category")
    ap.add_argument("--no-family", action="store_true")
    ap.add_argument("-h", "--help", action="store_true")
    args = ap.parse_args()

    if args.help:
        print(__doc__)
        return

    data = load()
    cats = data["categories"]
    entries = data["entries"]

    if args.command == "list":
        if args.target not in cats:
            sys.exit(f"Категории: {', '.join(cats)}")
        idx = cats.index(args.target)
        rows = [e for e in entries if e[2] == idx]
        if args.weight:
            rows = [e for e in rows if e[1] == args.weight]
        print(f"{args.target}: {len(rows)} гарнитур, показано {min(len(rows), args.limit)}\n")
        for entry in rows[:args.limit]:
            print("  " + label(entry, cats))
        return

    if args.command == "info":
        i = find(entries, args.target)
        entry = entries[i]
        print(label(entry, cats) + "\n")
        vals = decode(entry[4], len(data['features']))
        for feat, val in zip(data["features"], vals):
            print(f"  {feat:<12} {'—' if val is None else int(val)}")
        return

    # like / unlike
    i = find(entries, args.target)
    width = len(data['features'])
    vectors = normalize([vector(e, width) for e in entries])
    base = vectors[i]

    pool = range(len(entries))
    if args.category:
        if args.category not in cats:
            sys.exit(f"Категории: {', '.join(cats)}")
        want = cats.index(args.category)
        pool = [j for j in pool if entries[j][2] == want]

    if args.no_family:
        family = entries[i][0].split()[0].lower()
        pool = [j for j in pool if entries[j][0].split()[0].lower() != family]

    scored = [(distance(base, vectors[j]), j) for j in pool if j != i]
    scored = [s for s in scored if s[0] != math.inf]
    scored.sort(reverse=(args.command == "unlike"))

    head = "похожие на" if args.command == "like" else "непохожие на"
    print(f"{head} {entries[i][0]}:\n")
    for dist, j in scored[:args.limit]:
        print(f"  {dist:.4f}  {label(entries[j], cats)}")


if __name__ == "__main__":
    main()
