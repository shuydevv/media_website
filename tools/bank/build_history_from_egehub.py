"""Сборка банка заданий по истории (станция «Задания», зал историков).

    python -I tools/bank/build_history_from_egehub.py ../data_ege_istoriia/all.json

Пишет docs/bank_history/tasks.json (заливает `php artisan bank:import
--subject=history`), docs/bank_history/Отчёт сборки.md и картинки в
docs/bank_history/images/. Пересобирать можно сколько угодно: правки автора
в админке импорт не перетирает.

Нумерация — ЕГЭ 2027 (22 номера): 1–12 — первая часть, 13–22 — вторая.
Баллы — из демоверсии 2027, а не из выгрузки (там встречаются старые).
"""
import hashlib
import json
import re
import shutil
import sys
from collections import Counter
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from build_from_egehub import (  # noqa: E402
    LINE_PREFIX, SOURCE_TAIL, clean, clean_decision, compliance, norm, split_options,
)

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'docs' / 'bank_history'

# Максимальный балл номера — «Система оценивания» демоверсии ЕГЭ 2027.
MAX = {1: 2, 2: 1, 3: 2, 4: 3, 5: 2, 6: 2, 7: 2, 8: 1, 9: 1, 10: 1, 11: 1, 12: 2,
       13: 2, 14: 2, 15: 2, 16: 2, 17: 2, 18: 3, 19: 3, 20: 2, 21: 3, 22: 2}

# Раздел выгрузки → период (те же 8, что в датах и личностях). Темы, где
# раздел шире периода, — в THEME_ERA.
SECTION_ERA = {
    'domonogolskayarus': '1', '2ruspodigom': '2', '3moskovskoecarstvo1617vekov': '3',
    '4rascvetabsolyutizma18vek': '4', '5pervayapolovina19veka': '5', '6vtorayapolovina19veka': '5',
    '7padenieimperiiotnikolaya2dooktyabrya1917goda': '6', '819181939otsovetskojrossiidovov': '7',
    '9vov': '7', '10vtorayapolovina20veka': '7', '11russia': '8', '12vsemirka': 'world',
}
THEME_ERA = [('2.1.', '1'), ('3.1.', '2'), ('8.1.', '6'), ('8.2.', '6'), ('10.9.', '8')]
# Границы периодов — как в docs/history/events_base.json.
ERA_YEARS = [('1', 800, 1300), ('2', 1301, 1597), ('3', 1598, 1688), ('4', 1689, 1800),
             ('5', 1801, 1893), ('6', 1894, 1921), ('7', 1922, 1991), ('8', 1992, 2030)]

# Задания без номера («Тренировочные тесты»): номер — по формулировке, и
# только если формат ровно экзаменационный (проверяется ниже).
BY_TEXT = [
    (1, r'^Установите соответствие между событиями( \([^)]*\))? и годами'),
    (2, r'^Расположите в хронологической последовательности'),
    (3, r'^Установите соответствие между процессами'),
    (4, r'^Заполните пустые ячейки таблицы'),
    (5, r'^Установите соответствие между событиями.{0,40} и (их )?участниками'),
    (6, r'^Прочтите отрывок из (исторического )?источника'),
    (7, r'^Установите соответствие между памятниками культуры'),
]
# Слитные ответы бланка → как показать ученику (проверка пробелы не видит).
SPLIT = {
    'хазарскийкаганат': 'Хазарский каганат', 'волжскаябулгария': 'Волжская Булгария',
    'словенеильменские': 'словене ильменские', 'ледовоепобоище': 'Ледовое побоище',
    'засадныйполк': 'засадный полк', 'кореннойперелом': 'коренной перелом',
    'молодаягвардия': 'Молодая гвардия', 'московскаябитва': 'Московская битва',
    'северскийдонец': 'Северский Донец', 'стрелковоеоружие': 'стрелковое оружие',
    'союзсоветскихсоциалистическихреспублик': 'Союз Советских Социалистических Республик',
    'алексеймихайлович': 'Алексей Михайлович', 'аннаиоанновна': 'Анна Иоанновна',
    'барклайдетолли': 'Барклай-де-Толли', 'борисгодунов': 'Борис Годунов',
    'бородинскоесражение': 'Бородинское сражение', 'великоепосольство': 'Великое посольство',
    'временноеправительство': 'Временное правительство', 'втораямировая': 'Вторая мировая',
    'дмитрийдонской': 'Дмитрий Донской', 'ивангрозный': 'Иван Грозный',
    'калачнадону': 'Калач-на-Дону', 'крымскоеханство': 'Крымское ханство',
    'ливонскийорден': 'Ливонский орден', 'марфаборецкая': 'Марфа Борецкая',
    'нижнийновгород': 'Нижний Новгород', 'переяславльрязанский': 'Переяславль-Рязанский',
    'русскоиранской': 'русско-иранской', 'русскояпонская': 'русско-японская',
    'санктпетербург': 'Санкт-Петербург', 'советвсейземли': 'Совет всей земли',
    'советскофинская': 'советско-финская', 'царствопольское': 'Царство Польское',
    'царствопольским': 'Царство Польское', 'ярославмудрый': 'Ярослав Мудрый',
    'александрневский': 'Александр Невский',
}
# «иванчетвертый» → «Иван Четвёртый».
RULER = re.compile(r'(александра?|василий|екатерина|николая?й?|павел|сигизмунд|фридрих|иван|пётр|петр)(перв|втор|трет|четв)(\S+)')
QUESTION = re.compile(r'(Укажите|Назовите|Напишите|Запишите|Объясните|Какой|Какая|Какое|Какие|Каких|Каков|Кто|Кого|Когда|Что|Чем|Почему|В чём|В чем|В каком|К какому|С какой|Как |На основе|Используя|Приведите|О каком|Сколько|При ответе|Выберите|Согласно|По мнению)')


def clean_cells(text):
    """clean(), но с сохранением колонок: там табуляция — граница ячейки."""
    return re.sub(r' *¦ *', '\t', clean((text or '').replace('\t', '¦')))


def line_number(task):
    m = re.fullmatch(r'Линия (\d+)', task['line']['name'])
    return int(m.group(1)) if m else None


def era_of(task, text):
    section = task['section']['slugCode']
    theme = (task.get('theme') or {}).get('name', '')
    era = next((e for p, e in THEME_ERA if theme.startswith(p)), SECTION_ERA.get(section))
    if era == 'world':
        return era
    # Метки разделов в выгрузке иногда врут: если ВСЕ годы задания лежат в
    # другом периоде — верим годам. Нет раздела — тоже по годам.
    years = [int(y) for y in re.findall(r'(?<!\d)(8\d\d|9\d\d|1\d{3}|20[0-2]\d)(?!\d)(?=\s*[-–—,;.)]|\s*г|\s*$)', text, re.M)]
    eras = {e for y in years for e, a, b in ERA_YEARS if a <= y <= b}
    if era is None:
        return next(iter(eras)) if len(eras) == 1 else 'mix'
    if len(years) >= 3 and len(eras) == 1:
        return next(iter(eras))
    return era


def inline_matching(text):
    """«А) …\\t1) …» строкой → (вступление, matches) или None."""
    left = re.findall(r'(?:^|[\n\t])\s*([А-Г])\)\s*(.+?)(?=[\n\t]|$)', text)
    right = re.findall(r'(?:^|[\n\t])\s*(\d)\)\s*(.+?)(?=[\n\t]|$)', text)
    if [l for l, _ in left] != list('АБВГ') or not 5 <= len(right) <= 6:
        return None
    right.sort(key=lambda r: int(r[0]))
    if [int(n) for n, _ in right] != list(range(1, len(right) + 1)):
        return None
    intro = text.split('\n')[0].strip()
    strip = lambda s: s.strip().rstrip(';').strip()  # noqa: E731
    return intro, {'left': [strip(t) for _, t in left], 'right': [strip(t) for _, t in right]}


def table_task(text):
    """Задание 4 → (вступление, таблица как у домашек, варианты) или None."""
    m = re.search(r'пропущенные элементы\s*:?', text, re.I)
    if not m:
        return None
    parsed = split_options('x\n' + re.sub(r'^\s*З\)', '3)', text[m.end():].strip(), flags=re.M))
    if not parsed or not 8 <= len(parsed[1]) <= 9:
        return None
    text_before = text[:m.start()]
    lines = [x for x in text_before.split('\n') if x.strip()]
    rows = [[c.strip() for c in x.split('\t')] for x in lines if '\t' in x]
    intro = ' '.join(x.strip() for x in lines if '\t' not in x)
    if len(rows) < 3 or len({len(r) for r in rows}) != 1:
        return None
    blanks = []
    for row in rows[1:]:
        for i, cell in enumerate(row):
            k = re.fullmatch(r'[_\s.…(]*([А-Е])[_\s.…)]*', cell)
            if k:
                row[i] = ''
                blanks.append({'r': rows.index(row) - 1, 'c': i, 'key': k.group(1), 'value': ''})
    blanks.sort(key=lambda b: b['key'])
    if [b['key'] for b in blanks] != list('АБВГДЕ'):
        return None
    return intro, {'cols': rows[0], 'rows': rows[1:], 'blanks': blanks}, parsed[1]


def split_source(text):
    """Отрывок и вопрос после него → (текст, вопрос)."""
    lines = text.split('\n')
    if len(lines) < 2:
        return None, text
    for i in range(len(lines) - 1, 0, -1):
        if not QUESTION.match(LINE_PREFIX.sub('', lines[i].strip())):
            i += 1
            break
    passage, question = '\n'.join(lines[:i]).strip(), '\n'.join(lines[i:]).strip()
    return (passage, question) if len(passage) >= 200 and len(question) >= 15 else (None, text)


def word_answer(raw):
    """Ответ словом: варианты через «|», первый — тот, что покажем."""
    parts = [p.strip(' .«»"“”') for p in re.split(r'[;/|]|\s+или\s+', raw or '') if p.strip()]
    out = []
    for p in parts:
        key = p.lower()
        if key in SPLIT:
            p = SPLIT[key]
        m = re.fullmatch(r'(двадцать|тридцать|сорок|пятьдесят|шестьдесят|семьдесят|восемьдесят|девяносто)(\S{4,})', key)
        if m and m.group(2) != 'ый':
            p = f'{m.group(1)} {m.group(2)}'
        m = RULER.fullmatch(key)
        if m:
            p = f'{m.group(1).capitalize()} {(m.group(2) + m.group(3)).capitalize()}'
        p = p[:1].upper() + p[1:]
        if p not in out:
            out.append(p)
        # Проверка не видит пробелов, но видит дефис — принимаем и без него.
        if '-' in p and p.replace('-', '') not in out:
            out.append(p.replace('-', ''))
    return '|'.join(out)


def build(source):
    data = json.loads(Path(source).read_text(encoding='utf-8'))
    src_dir = Path(source).resolve().parent
    out, skipped = [], Counter()
    for t in sorted(data['tasks'], key=lambda t: int(t['id'])):
        text, body = clean(t['text']), clean(t['body'])
        number = line_number(t)
        tagged = number is not None
        if not tagged:
            number = next((n for n, p in BY_TEXT if re.search(p, text)), None)
            if number is None:
                skipped['без номера и не в формате ЕГЭ'] += 1
                continue
        decision = clean_decision(t.get('decision'))
        images = [Path(i).name for i in t.get('images') or []]
        row = {
            'id': f"eh-{t['id']}", 'ext': int(t['id']), 'number': number,
            'block': era_of(t, f"{text}\n{body}\n{json.dumps(t.get('complience'), ensure_ascii=False)}"),
            'theme': clean(t['theme']['name']).rstrip('.') if t.get('theme') else None,
            'max': MAX[number], 'passage': None, 'options': None, 'matches': None, 'table': None,
            'left_title': None, 'right_title': None, 'explanation': None,
            'image': images[0] if images else None, 'group': None,
            'status': 'active', 'issue': None, 'also': [], 'ordered': False,
        }

        def hide(why):
            if row['status'] == 'active':
                row.update(status='hidden', issue=why)

        digits = re.sub(r'\D', '', t.get('answer') or '')
        row.update(type='test', question=text, answer=digits)
        full = '\n'.join(x for x in (text, body) if x)
        cells = '\n'.join(x for x in (clean_cells(t['text']), clean_cells(t['body'])) if x)

        if number in (1, 3, 5, 7):
            row['type'] = 'matching'
            if t['form']['slugCode'] == 'COMPLIANCE':
                c = compliance(t)
                row.update(matches={'left': c['left'], 'right': c['right']}, answer=c['answer'],
                           left_title=c['left_title'], right_title=c['right_title'])
            else:
                parsed = inline_matching(cells)
                if parsed:
                    row.update(question=parsed[0], matches=parsed[1])
            m = row['matches']
            if not m or len(m['left']) != 4 or not 5 <= len(m['right']) <= 6:
                hide('соответствие не в формате ЕГЭ (4 буквы, 5–6 вариантов)')
            elif len(row['answer']) != 4 or any(not 1 <= int(d) <= len(m['right']) for d in row['answer']):
                hide('ответ не сходится с соответствием')
        elif number == 2:
            row['ordered'] = True
            parsed = split_options(full)
            if parsed:
                row.update(question='\n'.join(x for x in (parsed[0], parsed[2]) if x), options=parsed[1])
            else:
                # События строками без цифр: нумеруем сами, ответ — по порядку строк.
                lines = [x.strip() for x in full.split('\n') if x.strip()]
                if len(lines) == 4:
                    row.update(question=lines[0], options=[x.rstrip('.;') for x in lines[1:]])
            if not row['options'] or len(row['options']) != 3 or sorted(row['answer']) != list('123'):
                hide('хронология не в формате ЕГЭ (3 события)')
            elif not tagged and row['answer'] == '123':
                # В безномерных тестах события часто уже стоят по порядку —
                # ответ «123» угадывается. Переставляем.
                a, b, c = row['options']
                row.update(options=[b, c, a], answer='312')
        elif number == 4:
            parsed = table_task(cells)
            if not parsed:
                hide('таблица не распознана')
            else:
                intro, table, options = parsed
                row.update(question=intro, table=table, options=options, type='table')
                if len(row['answer']) != 6 or any(not 1 <= int(d) <= len(options) for d in row['answer']):
                    hide('ответ не сходится с таблицей')
        elif number in (6, 12):
            parsed = split_options(full[full.rfind('»') + 1:]) if '»' in full else None
            head = full[:full.rfind('»') + 1] if parsed else ''
            # Кавычки бывают и в самих суждениях — тогда ищем список с начала.
            if not parsed or len(parsed[1]) < 5:
                parsed, head = split_options(full), ''
            if not parsed or not 5 <= len(parsed[1]) <= 6:
                hide('список суждений не распознан')
            else:
                intro = '\n'.join(x for x in (head, parsed[0], parsed[2]) if x)
                row.update(question=intro, options=parsed[1])
                if not row['answer'] or any(not 1 <= int(d) <= len(parsed[1]) for d in row['answer']):
                    hide('ответ не сходится со списком')
            if number == 12 and not row['image']:
                hide('нет картинки')
        elif number in (8, 9, 10, 11):
            row.update(type='word', question=full, answer=word_answer(t.get('answer')))
            if not row['image']:
                hide('нет картинки')
            if len(row['answer'].split('|')[0]) > 40:
                hide('ответ словом длиннее бланка')
        else:
            row['type'] = 'image_written' if row['image'] else 'written'
            row['answer'] = decision
            if number == 18 and body:
                row.update(passage=body, question=text)
            elif number in (13, 14, 15, 18):
                row['passage'], row['question'] = split_source(full)
            else:
                row['question'] = full
            if number in (13, 14) and not row['passage'] and len(full) < 200:
                hide('нет отрывка')
            if number in (16, 17) and not row['image']:
                hide('нет картинки')
            if len(images) > 1:
                hide('несколько картинок — не склеены')
            if number == 22 and re.search(r'Аргумент для ', full):
                hide('№ 22 в формате 2026 года (аргумент для другой страны)')
            if number == 20 and re.search(r'[Пп]риведите (один )?(любой )?(исторический )?факт', full):
                hide('№ 20 в формате 2026 года')
            if not decision:
                hide('нет образца ответа')

        if number <= 12:
            row['explanation'] = decision or None
            if not row['answer']:
                hide('нет ответа')
        row['question'] = SOURCE_TAIL.sub('', LINE_PREFIX.sub('', re.sub(r'^\d{2}\.\d{4}\s+', '', row['question']))).strip()
        out.append(row)

    # Дубли: оставляем первое, остальные — в also.
    seen, rows = {}, []
    for row in out:
        key = '|'.join([str(row['number']), norm(row['passage']), norm(row['question']),
                        norm(json.dumps([row['options'], row['matches'], row['table']], ensure_ascii=False)),
                        row['answer'] if row['number'] <= 12 else '', row['image'] or ''])
        if key in seen:
            seen[key]['also'].append(row['ext'])
        else:
            seen[key] = row
            rows.append(row)

    images = OUT / 'images'
    images.mkdir(parents=True, exist_ok=True)
    for row in rows:
        if row['image'] and row['status'] == 'active':
            src = src_dir / 'images' / row['image']
            if src.exists():
                shutil.copy2(src, images / src.name)
            else:
                row.update(image=None, status='hidden', issue='нет картинки')
    return rows, skipped, len(data['tasks'])


def report(rows, skipped, total):
    active = [r for r in rows if r['status'] == 'active']
    by_n, hidden = Counter(r['number'] for r in active), Counter(r['issue'] for r in rows if r['status'] != 'active')
    blocks = Counter(r['block'] for r in active)
    lines = ['# Банк заданий по истории — отчёт сборки', '',
             'Собрано `tools/bank/build_history_from_egehub.py`. Файл перезаписывается при каждой сборке.', '',
             f'- В выгрузке: {total}', f'- В тренажёре (active): {len(active)}',
             f'- Склеено дублей: {sum(len(r["also"]) for r in rows)}',
             f'- Первая часть без разбора: {sum(1 for r in active if r["number"] <= 12 and not r["explanation"])}',
             '', '## Не взято', '']
    lines += [f'- {k}: {v}' for k, v in (skipped + hidden).most_common()]
    lines += ['', '## По номерам', '', '| № | Заданий | Макс. балл |', '|---|---|---|']
    lines += [f'| {n} | {by_n[n]} | {MAX[n]} |' for n in MAX]
    lines += ['', '## По периодам', ''] + [f'- {k}: {v}' for k, v in sorted(blocks.items())]
    (OUT / 'Отчёт сборки.md').write_text('\n'.join(lines) + '\n', encoding='utf-8')


def main():
    if len(sys.argv) != 2:
        print(__doc__)
        sys.exit(1)
    OUT.mkdir(parents=True, exist_ok=True)
    rows, skipped, total = build(sys.argv[1])
    (OUT / 'tasks.json').write_text(json.dumps({
        'source': 'ege-hub.ru, история', 'subject': 'history', 'max_by_number': MAX, 'tasks': rows,
    }, ensure_ascii=False, indent=1), encoding='utf-8')
    report(rows, skipped, total)
    print(f'{len(rows)} заданий, в тренажёре {sum(r["status"] == "active" for r in rows)}')


if __name__ == '__main__':
    main()
