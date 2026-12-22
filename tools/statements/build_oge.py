"""Сборка базы «Верно — неверно» для ОГЭ по обществознанию из выгрузки ege-hub.

    python -I tools/statements/build_oge.py ../data_oge_obshhestvoznanie/all.json

Берёт задания «Верны ли следующие суждения…» (А и Б; линии 6, 10, 16 и «повторение
теории»): каждое суждение — отдельная карточка, верно ли оно — из ответа задания.
Пояснение — только из разбора задания: поделённый на А и Б (split) или разложенный
вручную (docs/statements_oge/explanations.json: id суждения → текст, null — в разборе
о нём ничего нет). Своего ничего не добавляем: нет пояснения — status no_explanation,
ученику такое суждение не показывается.

Политики и права в банке ОГЭ почти нет — они добраны из базы ЕГЭ списком
docs/statements_oge/from_ege.json (решение автора 19.12.2026).

Пишет docs/statements_oge/statements.json и «Вычитка.md»; заливка —
`php artisan statements:import --subject=oge`.
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'docs' / 'statements_oge'
MANUAL = OUT / 'explanations.json'
FROM_EGE = OUT / 'from_ege.json'
EGE_BASE = ROOT / 'docs' / 'statements' / 'statements.json'

# Как в банке ОГЭ (tools/bank/build_oge_from_egehub.py); Конституция и гражданство — в праве.
BLOCKS = {
    'grazhdanin-i-gosudarstvo': 'law',
    'chelovek-v-politicheskom-izmerenii': 'politics',
    'chelovek-v-ekonomicheskih-otnosheniyah': 'economy',
    'obshchestvo-v-kotorom-my-zhivyom': 'society',
    'chelovek-i-ego-socialnoe-okruzhenie': 'society',
    'chelovek-v-mire-kultury': 'society',
    'chelovek-v-sisteme-socialnyh-otnoshenij': 'social',
    'chelovek-kak-uchastnik-pravovyh-otnoshenij': 'law',
}
TITLES = {'society': 'Человек и общество', 'economy': 'Экономика', 'social': 'Социальные отношения',
          'politics': 'Политика', 'law': 'Право'}

PAIR = re.compile(r'(?:^|\n)\s*[АA][.)]\s*(.+?)\n\s*Б[.)]\s*(.+)', re.S)
ABOUT = re.compile(r'(?:суждени|утверждени|высказывани)\w*\s+((?:обо|об|о)\s+.+?)\s*[?:.]?\s*$', re.I | re.S)
# Начало части разбора про суждение: «Суждение А верно, так как …», «А верно: …».
PART = re.compile(r'(?:^|(?<=[.\s]))(?:суждение\s+)?([АБ])\s+(?:также\s+)?(неверно|верно|ошибочно|правильно|некорректно)\b'
                  r'\s*(?:[,:.—–-]+\s*)?(?:(?:так как|потому что|поскольку|ведь|ибо)\s+)?', re.I)
TRUE_WORDS = {'верно', 'правильно'}
EXPECTED = {'1': (True, False), '2': (False, True), '3': (True, True), '4': (False, False)}


def clean(text):
    text = re.sub('[\u200b\ufeff\u2060\u00ad]', '', text or '')
    text = re.sub('[\u00a0\u202f]|&nbsp;', ' ', text).replace('\r', '')
    text = re.sub(r'[ \t]+', ' ', text)
    return re.sub(r' *\n *', '\n', text).strip()


def sentence(text):
    """Одна строка с большой буквы и точкой в конце."""
    text = re.sub(r'\s+', ' ', text).strip(' ;,')
    text = re.sub(r'\s+-\s+', ' — ', text)
    if not text:
        return ''
    text = text[0].upper() + text[1:]
    return text if text[-1] in '.!?…' else text + '.'


def norm(text):
    return re.sub(r'[^0-9a-zа-я]', '', text.lower().replace('ё', 'е'))


def split(decision, truth):
    """Разбор → [про А, про Б]; None — части нет или делить небезопасно."""
    marks = list(PART.finditer(decision))
    if sorted(m.group(1).upper() for m in marks) != ['А', 'Б']:
        return [None, None]
    parts = [None, None]
    for i, m in enumerate(marks):
        who = 'АБ'.index(m.group(1).upper())
        if (m.group(2).lower() in TRUE_WORDS) != truth[who]:
            return [None, None]
        end = marks[i + 1].start() if i + 1 < len(marks) else len(decision)
        text = sentence(decision[m.end():end])
        # Обрывки и ссылки на буквы второго суждения — только руками.
        if len(text) < 25 or re.search(r'[Сс]уждени|\bБ\b|(?<![.!?] )(?<!^)\bА\b', text):
            return [None, None]
        parts[who] = text
    return parts


def build(source):
    tasks = json.loads(Path(source).read_text(encoding='utf-8'))['tasks']
    manual = json.loads(MANUAL.read_text(encoding='utf-8')) if MANUAL.exists() else {}
    rows, todo, used = [], [], set()
    for t in sorted(tasks, key=lambda t: t['id']):
        text = clean(t['text'])
        m = PAIR.search(text)
        stem = text[:m.start()].strip() if m else ''
        if not m or 'верн' not in stem.lower():
            continue
        answer = str(t['answer'] or '').strip()
        if answer not in EXPECTED:
            print('пропуск, ответ:', t['id'], answer)
            continue
        truth = EXPECTED[answer]
        decision = clean(t['decision'])
        auto = split(decision, truth)
        about = ABOUT.search(stem)
        for i, letter in enumerate('ab'):
            key = f"oge-{t['id']}-{letter}"
            explanation = auto[i]
            if key in manual:
                explanation = manual[key]
                used.add(key)
            elif decision and not auto[i]:
                todo.append((t, stem, m.groups(), truth, decision))
            rows.append({
                'id': key, 'block': BLOCKS[t['section']['slugCode']],
                'about': re.sub(r'\s+', ' ', about.group(1)) if about else None,
                'text': sentence(m.group(i + 1)), 'is_true': truth[i],
                'explanation': explanation or None, 'correction': None,
                'status': 'active' if explanation else 'no_explanation', 'issue': None,
                'source': {'task': t['id'], 'theme': (t.get('theme') or {}).get('name')},
            })
    if set(manual) - used:
        print('Лишние ключи в explanations.json:', sorted(set(manual) - used))
    return rows, todo


def from_ege():
    """Отобранное из базы ЕГЭ: текст и пояснение — оттуда же, правки опечаток — fix."""
    data = json.loads(FROM_EGE.read_text(encoding='utf-8'))
    base = {s['id']: s for s in json.loads(EGE_BASE.read_text(encoding='utf-8'))['statements']}
    rows = []
    for block in ('politics', 'law'):
        for key in data[block]:
            s = {**base[key], **data['fix'].get(key, {})}
            if s['status'] != 'active':
                print('пропуск, в базе ЕГЭ не active:', key)
                continue
            if 'ЕГЭ' in s['text'] + s['explanation']:
                sys.exit(f'{key}: в тексте упомянут ЕГЭ')
            rows.append({
                'id': f'oge-{key}', 'block': block, 'about': s['about'], 'text': sentence(s['text']),
                'is_true': s['is_true'], 'explanation': s['explanation'], 'correction': s['correction'],
                'status': 'active', 'issue': None,
                # Без task: это номер задания ЕГЭ, а не ОГЭ.
                'source': {'ege': key, 'theme': s['source'].get('theme')},
            })
    return rows


def dedupe(rows):
    """Одинаковые суждения: остаётся то, у которого есть пояснение; спорные — на проверку."""
    kept = {}
    for row in rows:
        k = norm(row['text'])
        old = kept.get(k)
        if old is None:
            kept[k] = row
            continue
        if old['is_true'] != row['is_true']:
            old.update(status='check', issue=f"В {row['id']} то же суждение с другим ответом")
            continue
        if old['status'] == 'no_explanation' and row['status'] == 'active':
            kept[k] = row
            row, old = old, row
        else:
            row, old = row, old
        old.setdefault('also', []).append(row['id'])
    return list(kept.values())


def proofread(rows):
    out = ['# Верно — неверно, ОГЭ: вычитка', '',
           'Суждения, ответы и пояснения — из банка заданий ОГЭ; с id `oge-eh-…` — отобраны из базы ЕГЭ. '
           'Ученику видны только эти.', '']
    for block, title in TITLES.items():
        part = [r for r in rows if r['block'] == block and r['status'] == 'active']
        out += [f'## {title} — {len(part)}', '']
        for r in part:
            out += [f"- {'✅' if r['is_true'] else '❌'} **{r['text']}** ({r['id']})  ", f"  {r['explanation']}"]
        out.append('')
    (OUT / 'Вычитка.md').write_text('\n'.join(out), encoding='utf-8')


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')
    rows, todo = build(sys.argv[1])
    rows = dedupe(rows + from_ege())
    comment = ('База «Верно — неверно» для ОГЭ. Собирает tools/statements/build_oge.py; заливка — '
               'php artisan statements:import --subject=oge. Пояснения правятся в explanations.json, '
               'отбор из базы ЕГЭ — from_ege.json.')
    (OUT / 'statements.json').write_text(
        json.dumps({'_comment': comment, 'statements': rows}, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    proofread(rows)
    print('Всего', len(rows), Counter(r['status'] for r in rows))
    active = [r for r in rows if r['status'] == 'active']
    print('Активные:', Counter(r['block'] for r in active), 'верных', sum(r['is_true'] for r in active))
    print('Разложить вручную:', len({t['id'] for t, *_ in todo}))
    if '--todo' in sys.argv:
        seen = set()
        for t, stem, (a, b), truth, decision in todo:
            if t['id'] in seen:
                continue
            seen.add(t['id'])
            print(f"#{t['id']} А{'+' if truth[0] else '-'} {' '.join(a.split())} | Б{'+' if truth[1] else '-'} {' '.join(b.split())} >> {' '.join(decision.split())}")
