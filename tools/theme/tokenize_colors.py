"""
Перевод жёстких цветов в <style>-блоках Blade-шаблонов на токены темы.

    python tools/theme/tokenize_colors.py resources/views/student/dashboard.blade.php [...]
    python tools/theme/tokenize_colors.py --check resources/views/student   # только отчёт
    python tools/theme/tokenize_colors.py public/css/live-chat.css           # .css — весь файл

Что делает (только внутри <style>…</style>, JS и разметку не трогает):
  - hex, близкий к цвету палитры (расстояние RGB <= MAX_DIST), становится
    rgb(var(--d-<шкала>-<ступень>, <исходный цвет>)). Переменные --d-*
    объявлены только в тёмной теме (tailwind.config.js), поэтому днём цвет
    ровно прежний, а ночью — тёмный вариант ближайшего токена;
  - белый в background*/border* становится поверхностью карточки
    rgb(var(--d-surface, 255 255 255)); белый текст/обводка/иконки на цветном
    остаются белыми;
  - декоративные свойства (text-shadow, -webkit-text-stroke, filter) не
    трогает: обводки надписей поверх картинок должны быть одинаковыми днём и
    ночью;
  - строки с пометкой /* theme:keep */ пропускает.

Что не распознано — печатает, это доводится руками (var(--text), --glass и т.п.,
см. блок «Тёмная тема» в resources/css/app.css).
"""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
MAX_DIST = 18

# Серая палитра кабинета (app.css, .student-portal) — ей соответствуют gray-*
# в кабинете; плюс стандартные шкалы Tailwind и apple-* из tailwind.config.js.
PORTAL_GRAY = {
    50: 'F8FAFC', 100: 'F1F6F9', 200: 'E1E9EF', 300: 'CBD8E1', 400: '94A9B8',
    500: '657B8B', 600: '485C6A', 700: '344856', 800: '1D2E3A', 900: '0F1E29',
}


def load_palette():
    import json
    import subprocess
    js = (
        "const c=require('./tailwind.config.js').theme.extend.colors;"
        "const tw=require('tailwindcss/colors');"
        "const out={};"
        "for(const [n,r] of Object.entries(c)){"
        "  for(const [k,v] of Object.entries(r)){"
        "    const m=/--c-([a-z-]+)-(\\d+), (\\d+) (\\d+) (\\d+)/.exec(v);"
        "    if(m) out[m[1]+'-'+m[2]]=[+m[3],+m[4],+m[5]];"
        "  }"
        "}"
        "console.log(JSON.stringify(out));"
    )
    raw = subprocess.check_output(['node', '-e', js], cwd=ROOT, text=True)
    pal = {k: tuple(v) for k, v in json.loads(raw).items()}
    # gray/zinc в кабинете — серо-голубые: сопоставляем с ними, а не с
    # нейтральными дефолтами Tailwind.
    for k in list(pal):
        if k.startswith(('gray-', 'zinc-')):
            del pal[k]
    for step, hx in PORTAL_GRAY.items():
        pal[f'gray-{step}'] = hex_rgb(hx)
    # Нейтральные gray/zinc Tailwind в старых стилях — тоже на серую шкалу.
    tw = json.loads(subprocess.check_output(['node', '-e',
        "const t=require('tailwindcss/colors');console.log(JSON.stringify({gray:t.gray,zinc:t.zinc}))"],
        cwd=ROOT, text=True))
    pal = [(k, v) for k, v in pal.items()]
    for ramp in tw.values():
        for step, hx in ramp.items():
            pal.append((f'gray-{step}', hex_rgb(hx)))
    return pal


def hex_rgb(h):
    h = h.lstrip('#')
    if len(h) == 3:
        h = ''.join(c * 2 for c in h)
    return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))


def nearest(rgb, pal):
    best, bd = None, 10 ** 9
    for name, p in pal:
        d = sum((a - b) ** 2 for a, b in zip(rgb, p)) ** .5
        if d < bd:
            best, bd = name, d
    return best, bd


HEX = re.compile(r'#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b')
SKIP_PROPS = ('text-shadow', '-webkit-text-stroke', 'filter', 'outline')
SURFACE_PROPS = ('background', 'border')


DECL = re.compile(r'(?<![\w-])(-{0,2}[a-z][a-z-]*)\s*:\s*([^;{}]*)')
RGBA = re.compile(r'rgba\((\d{1,3}), ?(\d{1,3}), ?(\d{1,3}), ?(0?\.\d+|1)\)')
WHITE_RGBA = re.compile(r'rgba\(255, ?255, ?255, ?(0?\.\d+|1)\)')


def convert_value(prop, value, pal, misses):
    if prop.startswith(SKIP_PROPS):
        return value
    surface = prop.startswith(SURFACE_PROPS) or prop in ('--fill', '--hover')

    def repl(mo):
        rgb = hex_rgb(mo.group(1))
        if rgb == (255, 255, 255):
            return 'rgb(var(--d-surface, 255 255 255))' if surface else mo.group(0)
        name, d = nearest(rgb, pal)
        if d > MAX_DIST:
            misses.append(mo.group(0))
            return mo.group(0)
        return f'rgb(var(--d-{name}, {" ".join(map(str, rgb))}))'

    value = HEX.sub(repl, value)

    def repl_rgba(mo):
        rgb = tuple(int(mo.group(i)) for i in (1, 2, 3))
        if rgb == (255, 255, 255) or max(rgb) < 80 or not prop.startswith(SURFACE_PROPS):
            # белый — ниже; тёмные (затемнения, тосты, кнопки поверх видео)
            # должны остаться тёмными и ночью — не трогаем
            return mo.group(0)
        name, d = nearest(rgb, pal)
        if d > MAX_DIST:
            misses.append(mo.group(0))
            return mo.group(0)
        return f'rgb(var(--d-{name}, {" ".join(map(str, rgb))}) / {mo.group(4)})'

    # Цветной полупрозрачный фон (rgba(248, 250, 252, .7)) — тоже на токен.
    value = RGBA.sub(repl_rgba, value)
    if surface:
        # Плотный белый (подложки, плашки) — поверхность; полупрозрачные
        # блики и стекло поверх картинок (< .5) остаются белыми.
        value = WHITE_RGBA.sub(
            lambda mo: f'rgb(var(--d-surface, 255 255 255) / {mo.group(1)})' if float(mo.group(1)) >= .5 else mo.group(0),
            value)
        value = re.sub(r'(?<![\w-])white(?![\w-])', 'rgb(var(--d-surface, 255 255 255))', value)
    return value


def convert_line(line, pal, misses):
    """Каждое объявление строки — по своему свойству: в однострочных правилах
    (.x { display: flex; background: #fff; }) свойств несколько. Строка-
    продолжение (вторая строка box-shadow) — без свойства: только не-белые."""
    if 'theme:keep' in line:
        return line
    if not DECL.search(line):
        return convert_value('', line, pal, misses)
    return DECL.sub(lambda m: m.group(1) + line[m.end(1):m.start(2)] + convert_value(m.group(1), m.group(2), pal, misses), line)


def process(path, pal, check):
    raw = path.read_bytes()
    eol = '\r\n' if b'\r\n' in raw else '\n'   # сохраняем переводы строк файла
    text = raw.decode('utf-8').replace('\r\n', '\n')
    out, in_style, misses, changed = [], False, [], 0
    whole_css = path.suffix == '.css'   # обычный .css — весь файл стили
    for line in text.splitlines(keepends=True):
        if whole_css or re.search(r'<style\b', line):
            in_style = True
        if in_style:
            new = convert_line(line, pal, misses)
            changed += new != line
            line = new
        if '</style>' in line:
            in_style = False
        out.append(line)
    if not check and changed:
        path.write_bytes(''.join(out).replace('\n', eol).encode('utf-8'))
    rel = path.relative_to(ROOT)
    print(f'{rel}: строк изменено {changed}, не распознано {len(misses)}'
          + (f' ({", ".join(sorted(set(misses)))})' if misses else ''))


def main():
    args = sys.argv[1:]
    check = '--check' in args
    targets = [a for a in args if a != '--check']
    pal = load_palette()
    for t in targets:
        p = Path(t)
        p = p if p.is_absolute() else ROOT / p
        files = sorted(p.rglob('*.blade.php')) if p.is_dir() else [p]
        for f in files:
            if f.suffix == '.css' or '<style' in f.read_text(encoding='utf-8'):
                process(f, pal, check)


if __name__ == '__main__':
    main()
