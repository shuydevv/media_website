"""Сборка банка заданий ОГЭ по обществознанию из выгрузки ege-hub.

    python -I tools/bank/build_oge_from_egehub.py ../data_oge_obshhestvoznanie/all.json

Пишет docs/bank_oge/tasks.json (его заливает
`php artisan bank:import docs/bank_oge/tasks.json --category=<id категории ОГЭ>`),
docs/bank_oge/Отчёт сборки.md и копирует картинки в docs/bank_oge/images/.
Пересобирать можно сколько угодно: правки автора в админке импорт не
перетирает (см. BankImporter).

Формат ОГЭ 2027 (демоверсия ФИПИ): 20 заданий, 32 балла. Развёрнутые —
1, 7, 8, 12, 17, 18, 19, 20; остальные проверяются автоматически:
- 2 — ответ словом (тип word, совпадение целиком);
- 3 — четыре цифры: две черты сходства, потом две черты различия; внутри
  пары порядок любой, поэтому в answer — все варианты через «|»;
- 14 — соответствие (matching), 2 балла;
- остальные — одна цифра (test).
«Задания на повторение теории» (суждения «верно ли») — не номер экзамена,
в банк не идут: это материал для будущего тренажёра «верно-неверно».
"""
import hashlib
import json
import re
import shutil
import sys
from collections import Counter
from itertools import permutations
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUT_DIR = ROOT / 'docs' / 'bank_oge'
OUT_JSON = OUT_DIR / 'tasks.json'
OUT_REPORT = OUT_DIR / 'Отчёт сборки.md'
IMG_DIR = OUT_DIR / 'images'

# Баллы ОГЭ 2027 по номерам — таблица автора (совпадает с демоверсией ФИПИ).
MAX = {1: 2, 2: 1, 3: 1, 4: 1, 5: 1, 6: 1, 7: 2, 8: 2, 9: 1, 10: 1,
       11: 1, 12: 4, 13: 1, 14: 2, 15: 1, 16: 1, 17: 2, 18: 2, 19: 2, 20: 3}
WRITTEN = {1, 7, 8, 12, 17, 18, 19, 20}
TEXT_TASKS = {18, 19, 20}

# Разделы ege-hub ОГЭ → блоки банка (те же ключи, что у ЕГЭ: config statements.blocks).
BLOCKS = {
    'grazhdanin-i-gosudarstvo': 'politics',
    'chelovek-v-politicheskom-izmerenii': 'politics',
    'chelovek-v-ekonomicheskih-otnosheniyah': 'economy',
    'obshchestvo-v-kotorom-my-zhivyom': 'society',
    'chelovek-i-ego-socialnoe-okruzhenie': 'society',
    'chelovek-v-mire-kultury': 'society',
    'chelovek-v-sisteme-socialnyh-otnoshenij': 'social',
    'chelovek-kak-uchastnik-pravovyh-otnoshenij': 'law',
}

READ_TEXT = re.compile(r'^\s*Прочитайте текст и выполните задани[ея]\.?\s*', re.I)
OPTION_MARK = re.compile(r'^\s*(\d)\s*[.)]\s*')
TABLE_HEADER = re.compile(r'^\s*Черты сходства\s+Черты различия\s*$', re.I)
SOURCE_TAIL = re.compile(r'\n?\s*Источник\s*:\s*[^\n]*\s*$', re.I)


def clean(text):
    if text is None:
        return ''
    text = text.replace('​', '').replace('﻿', '').replace('⁠', '')
    text = text.replace(' ', ' ').replace(' ', ' ').replace('&nbsp;', ' ')
    text = text.replace('\r\n', '\n').replace('\r', '\n')
    text = re.sub(r'([а-яё])- ([а-яё])', r'\1\2', text)
    text = re.sub(r'[ ]+', ' ', text)
    text = re.sub(r' *\n *', '\n', text)
    text = re.sub(r'\n{3,}', '\n\n', text)
    return SOURCE_TAIL.sub('', text).strip()


def norm(text):
    return re.sub(r'[^0-9a-zа-я]', '', (text or '').lower().replace('ё', 'е'))


def line_number(task):
    slug = task['line']['slugCode']
    m = re.match(r'liniya-(\d+)-oge', slug)
    n = int(m.group(1)) if m else None
    return n if n in MAX else None  # 21 — «повторение теории»


def table_text(body):
    """Таблица из body («Флаг\\tПолотнище…») → строки «Флаг — Полотнище…»."""
    rows = []
    for line in clean(body).split('\n'):
        cells = [c.strip() for c in line.split('\t') if c.strip()]
        if cells:
            rows.append(' — '.join(cells))
    return '\n'.join(rows)


def options_from(body):
    """Варианты ответа: строки body, нумерация «1)»/«1.» снимается."""
    items = []
    for line in clean(body).split('\n'):
        if not line.strip() or TABLE_HEADER.match(line.replace('\t', ' ')):
            continue
        items.append(OPTION_MARK.sub('', line).strip().rstrip(';').strip())
    return [i for i in items if i]


def pair_variants(answer):
    """«1324» → «1324|3124|1342|3142»: внутри пар порядок не важен."""
    if not re.fullmatch(r'\d{4}', answer):
        return answer
    first = {''.join(p) for p in permutations(answer[:2])}
    second = {''.join(p) for p in permutations(answer[2:])}
    variants = [answer] + sorted(a + b for a in first for b in second if a + b != answer)
    return '|'.join(variants)


def compliance(task):
    c = task.get('complience') or {}
    rows = c.get('rows') or []
    letters = 'АБВГДЕЖ'
    left = [clean(r['first']) for r in rows if r.get('first')]
    right_rows = sorted((r for r in rows if r.get('second') and r.get('number')), key=lambda r: r['number'])
    right = [clean(r['second']) for r in right_rows]
    pairs = dict(re.findall(r'([А-Я])\s*(\d)', task.get('answer') or ''))
    answer = ''.join(pairs.get(letters[i], '') for i in range(len(left)))
    ok = left and right and len(answer) == len(left)
    return {
        'left': left, 'right': right, 'answer': answer if ok else '',
        'left_title': clean(c.get('firstLabel')).capitalize() or None,
        'right_title': clean(c.get('secondLabel')).capitalize() or None,
    }


def build(source):
    data = json.loads(Path(source).read_text(encoding='utf-8'))
    src_dir = Path(source).resolve().parent
    out, skipped, overridden = [], Counter(), 0

    for t in sorted(data['tasks'], key=lambda t: t['id']):
        number = line_number(t)
        if number is None:
            skipped[t['line']['name']] += 1
            continue
        if (t.get('maximumPoints') or MAX[number]) != MAX[number]:
            overridden += 1
        text, body = clean(t.get('text')), clean(t.get('body'))
        decision = clean(t.get('decision'))
        row = {
            'id': f"oge-{t['id']}", 'ext': t['id'], 'number': number,
            'block': BLOCKS.get(t['section']['slugCode']),
            'theme': clean(t['theme']['name']).rstrip('.') if t.get('theme') else None,
            'max': MAX[number],
            'passage': None, 'options': None, 'matches': None,
            'left_title': None, 'right_title': None,
            'explanation': None, 'image': None, 'group': None,
            'status': 'active', 'issue': None, 'also': [],
        }
        if t.get('images'):
            row['image'] = Path(t['images'][0]).name

        if number in WRITTEN:
            row['type'] = 'image_written' if row['image'] else 'written'
            if number in TEXT_TASKS:
                # Текст и вопрос — в text/body, в каком порядке — как придётся.
                a, b = READ_TEXT.sub('', text), READ_TEXT.sub('', body)
                passage, question = (a, b) if len(a) >= len(b) else (b, a)
                row['passage'], row['question'] = passage, question
                row['group'] = hashlib.sha1(norm(passage)[:300].encode()).hexdigest()[:12]
                if len(passage) < 300:
                    row.update(status='hidden', issue='18–20: нет текста-источника')
            else:
                row['question'] = '\n\n'.join(x for x in (text, body) if x)
            row['answer'] = decision  # образец ответа (его читают домашки и ИИ-проверка)
            if not decision:
                row.update(status='hidden', issue='нет образца ответа')
            if number in (7, 12) and not row['image']:
                row.update(status='hidden', issue='нет картинки (фото / диаграмма)')
        elif number == 14:
            c = compliance(t)
            row.update(type='matching', question=text, matches={'left': c['left'], 'right': c['right']},
                       left_title=c['left_title'], right_title=c['right_title'], answer=c['answer'],
                       explanation=decision or None)
            if not c['answer']:
                row.update(status='hidden', issue='не разобрано соответствие')
        elif number == 2:
            row.update(type='word', question='\n\n'.join(x for x in (text, table_text(t.get('body'))) if x),
                       answer=clean(t.get('answer')).strip(' .'), explanation=decision or None)
            if not row['answer']:
                row.update(status='hidden', issue='нет ответа')
        else:
            options = options_from(t.get('body'))
            question = '\n'.join(l for l in text.split('\n') if not TABLE_HEADER.match(l.replace('\t', ' ')))
            if not options:
                # Бывает, что варианты — последними строками условия, а body пуст.
                lines = [l for l in question.split('\n') if l.strip()]
                if len(lines) >= 5:
                    question = '\n'.join(lines[:-4])
                    options = [OPTION_MARK.sub('', l).strip().rstrip(';').strip() for l in lines[-4:]]
            answer = re.sub(r'\D', '', t.get('answer') or '')
            row.update(type='test', question=question, options=options or None, explanation=decision or None)
            if number == 3:
                if len(answer) != 4:
                    row.update(status='hidden', issue='3: ответ не из четырёх цифр')
                answer = pair_variants(answer)
            elif len(answer) != 1:
                row.update(status='hidden', issue=f'{number}: ответ не одна цифра')
            row['answer'] = answer
            if not answer:
                row.update(status='hidden', issue='нет ответа')
            elif options and any(int(ch) > len(options) for ch in answer if ch.isdigit()):
                row.update(status='hidden', issue='в ответе цифра больше числа вариантов')
            elif not options:
                row.update(status='hidden', issue='не распознаны варианты ответа')
        if not row['block']:
            row.update(status='hidden', issue='неизвестный раздел')
        out.append(row)

    # Дубли выгрузки — одно задание под разными id: первое остаётся, прочие — в also.
    seen, deduped = {}, []
    for row in out:
        key = norm(f"{row['number']}|{row['passage'] or ''}|{row['question']}|"
                   f"{json.dumps(row['options'] or row['matches'], ensure_ascii=False)}|{row['answer']}") + '|' + (row['image'] or '')
        if key in seen:
            seen[key]['also'].append(row['ext'])
            continue
        seen[key] = row
        deduped.append(row)

    IMG_DIR.mkdir(parents=True, exist_ok=True)
    for row in deduped:
        if row['image']:
            src = src_dir / 'images' / row['image']
            if src.exists():
                shutil.copy2(src, IMG_DIR / src.name)
            else:
                row.update(image=None, status='hidden', issue='нет картинки')

    return deduped, skipped, overridden, len(data['tasks'])


def report(rows, skipped, overridden, total):
    active = Counter(r['number'] for r in rows if r['status'] == 'active')
    hidden = Counter(r['issue'] for r in rows if r['status'] != 'active')
    lines = [
        '# Банк заданий ОГЭ — отчёт сборки', '',
        'Собрано `tools/bank/build_oge_from_egehub.py` из выгрузки ege-hub. Файл перезаписывается при каждой сборке.', '',
        f'- В выгрузке: {total} заданий',
        f'- Не номера экзамена (в банк не идут): ' + (', '.join(f'{k} — {v}' for k, v in skipped.items()) or 'нет'),
        f'- После склейки дублей: {len(rows)} (склеено {sum(len(r["also"]) for r in rows)})',
        f'- Активных: {sum(active.values())}, скрыто: {sum(hidden.values())}',
        f'- Балл в выгрузке не совпал с таблицей ОГЭ 2027 (взят из таблицы): {overridden}', '',
        '## Скрыто — почему', '',
    ]
    lines += [f'- {k}: {v}' for k, v in hidden.most_common()] or ['- ничего']
    lines += ['', '## По номерам', '', '| № | Активных | Макс. балл |', '|---|---|---|']
    lines += [f'| {n} | {active.get(n, 0)} | {MAX[n]} |' for n in MAX]
    OUT_REPORT.write_text('\n'.join(lines) + '\n', encoding='utf-8')


def main():
    if len(sys.argv) != 2:
        print(__doc__)
        sys.exit(1)
    rows, skipped, overridden, total = build(sys.argv[1])
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    OUT_JSON.write_text(json.dumps({
        'source': 'ege-hub.ru, ОГЭ обществознание, выгрузка 02.12.2026',
        'exam': 'oge',
        # Станция «Задания ОГЭ» (TaskSubject::OGE).
        'subject': 'oge',
        'max_by_number': {str(n): m for n, m in MAX.items()},
        'tasks': rows,
    }, ensure_ascii=False, indent=1), encoding='utf-8')
    report(rows, skipped, overridden, total)
    print(f'{len(rows)} заданий -> {OUT_JSON.relative_to(ROOT)}')


if __name__ == '__main__':
    main()
