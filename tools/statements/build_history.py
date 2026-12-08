"""Сборка базы «Верных суждений» по истории.

Порции лежат в docs/statements_history/: pilot.json, batch2.json, batch3.json…
(каждую автор вычитывает по своему «Порция N.md»). Скрипт склеивает их в
docs/statements_history/statements.json — формат statements:import:

    python tools/statements/build_history.py
    php artisan statements:import --subject=history

Правки суждений — в файлах порций, statements.json руками не правится:
он пересобирается целиком. Проверки: id не повторяются, период 1–8,
у неверного есть «как верно», у верного — нет, пояснение есть у всех,
уровень level — base (школьный минимум) или hard (решение автора 08.12.2026:
сложные открываются в периоде, когда пройдена его база).

Картинки к суждениям о культуре (решение автора 08.12.2026: картинка
появляется вместе с пояснением) берутся из базы культуры
docs/culture/culture_base.json: суждение получает картинку памятника,
который в нём назван. Название в кавычках («Тройка») ищется только в
кавычках — иначе «Степан Разин» восстания нашёл бы картину Сурикова.
Неверные совпадения — в NO_IMAGE, ручная привязка — поле image в порции.
"""
import json
import re
import sys
from pathlib import Path

DIR = Path(__file__).resolve().parents[2] / 'docs' / 'statements_history'
ERAS = {str(i) for i in range(1, 9)}
ROOT = DIR.parents[1]
CULTURE = ROOT / 'docs' / 'culture' / 'culture_base.json'

# Суждения, где название памятника совпало, а речь о другом.
NO_IMAGE = {
    'h-43414-d',  # фильм Эйзенштейна «Иван Грозный», не скульптура Антокольского
}
# Пояснения в скобках у названий, которые сами по себе не памятник:
# «Белый дом» и «Мамаев курган» встречаются в суждениях о 1993 г. и о битве.
NOT_ALIAS = {'санкт-петербург', 'мамаев курган', '«белый дом»'}


def norm(text: str) -> str:
    text = text.lower().replace('ё', 'е')
    return re.sub(r'\s+', ' ', text.replace('"', '«').replace('“', '«').replace('”', '»'))


def culture_names():
    """[(название для поиска, путь к картинке от корня проекта)], длинные — первыми."""
    if not CULTURE.exists():
        return []
    names = []
    for item in json.loads(CULTURE.read_text(encoding='utf-8'))['items']:
        if not item.get('image'):
            continue
        image = 'docs/culture/' + item['image']
        title = item['title']
        variants = {title}
        bare = re.sub(r'\s*\(.*?\)', '', title).strip()
        variants.add(bare)
        variants.update(
            m.strip() for m in re.findall(r'\((.*?)\)', title)
            if not m[:1].islower() and norm(m.strip()) not in NOT_ALIAS
        )
        # «Иван Грозный», «Нестор-летописец» — две работы одной строкой.
        variants.update(re.findall(r'«[^»]+»', title))
        for v in variants:
            v = norm(v)
            if len(v.strip('«» ')) >= 5:
                names.append((v, image))
    return sorted(names, key=lambda n: -len(n[0]))


def find_image(text: str, names) -> str | None:
    text = norm(text)
    best = None
    for name, image in names:
        if name.startswith('«'):
            pos = text.find(name)
        else:
            m = re.search(r'(?<![а-яa-z])' + re.escape(name) + r'(?![а-яa-z])', text)
            pos = m.start() if m else -1
        if pos >= 0 and (best is None or pos < best[0]):
            best = (pos, image)
    return best[1] if best else None


def batches():
    files = [DIR / 'pilot.json'] + sorted(
        DIR.glob('batch*.json'), key=lambda p: int(re.sub(r'\D', '', p.stem) or 0)
    )
    return [f for f in files if f.exists()]


def main() -> int:
    out, seen, errors = [], set(), []
    names = culture_names()
    for path in batches():
        data = json.loads(path.read_text(encoding='utf-8'))
        for s in data['statements']:
            where = f"{path.name}: {s.get('key')}"
            if s['key'] in seen:
                errors.append(f'{where}: id повторяется')
            seen.add(s['key'])
            if str(s['block']) not in ERAS:
                errors.append(f'{where}: период {s["block"]} — нужен 1–8')
            if not (s.get('explanation') or '').strip():
                errors.append(f'{where}: нет пояснения')
            if s.get('level') not in ('base', 'hard'):
                errors.append(f'{where}: уровень (level) — base или hard')
            if s['is_true'] and s.get('correction'):
                errors.append(f'{where}: у верного суждения есть «как верно»')
            if not s['is_true'] and not (s.get('correction') or '').strip():
                errors.append(f'{where}: у неверного нет «как верно»')
            image = s.get('image') or (None if s['key'] in NO_IMAGE else find_image(s['text'], names))
            if image and not (ROOT / image).exists():
                errors.append(f'{where}: нет картинки {image}')
            out.append({
                'id': s['key'],
                'block': str(s['block']),
                'text': s['text'],
                'is_true': s['is_true'],
                'level': s['level'],
                'explanation': s['explanation'],
                'correction': s.get('correction'),
                'status': s.get('status', 'active'),
                'source': {'task': s.get('source')},
                **({'image': image} if image else {}),
            })

    if errors:
        print('Не собрано, ошибки:', *errors, sep='\n  ')
        return 1

    (DIR / 'statements.json').write_text(json.dumps({
        '_comment': 'Собрано tools/statements/build_history.py из порций (pilot.json, batch*.json). '
                    'Руками не править — правки в порциях, потом пересборка.',
        'statements': out,
    }, ensure_ascii=False, indent=1), encoding='utf-8')
    true = sum(s['is_true'] for s in out)
    pics = sum('image' in s for s in out)
    base = sum(s['level'] == 'base' for s in out)
    print(f'уровни: база {base}, сложные {len(out) - base}')
    print(f'statements.json: {len(out)} суждений ({true} верных, {len(out) - true} неверных) '
          f'из {len(batches())} порций, с картинкой {pics}')
    if '--images' in sys.argv:
        for s in out:
            if 'image' in s:
                print(f"  {s['id']} | {s['text']} => {s['image'].rsplit('/', 1)[-1]}")
    return 0


if __name__ == '__main__':
    sys.exit(main())
