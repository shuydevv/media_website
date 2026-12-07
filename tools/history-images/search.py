"""Адресный поиск картинок на Commons по своим запросам.
python -I search.py <era_dir> <queries.json>   ({id: [запрос, ...]})
Дописывает кандидатов в <era_dir>/cands2.json, миниатюры — <era_dir>/cand2/."""
import json, sys, os
sys.path.insert(0, os.path.dirname(__file__))
from candidates import api, infos, pick_top, JUNK, COMMONS

sys.stdout.reconfigure(encoding='utf-8')
era_dir, qfile = sys.argv[1], sys.argv[2]
queries = json.load(open(qfile, encoding='utf-8'))
os.makedirs(os.path.join(era_dir, 'cand2'), exist_ok=True)
out = {}
for iid, qs in queries.items():
    names = []
    for q in qs:
        data = api(COMMONS, {'action': 'query', 'list': 'search', 'srsearch': q, 'srnamespace': 6, 'srlimit': 10})
        names += [h['title'].split(':', 1)[1] for h in (data or {}).get('query', {}).get('search', [])]
    names = [n for n in dict.fromkeys(names) if not JUNK.search(n)]
    inf = infos(names, COMMONS) if names else {}
    cands = [c for c in inf.values() if c['thumb'] and c['mime'] in ('image/jpeg', 'image/png')
             and (c['w'] or 0) >= 600 and (c['w'] or 0) / (c['h'] or 1) >= 0.95]
    top = pick_top(cands, era_dir, 'cand2', iid)
    out[iid] = {'title': iid, 'cands': top}
    print(iid, len(names), [c['file'][:50] + (' ч/б' if c['bw'] else '') + (' памятн' if c['monument'] else '') for c in top], flush=True)
json.dump(out, open(os.path.join(era_dir, 'cands2.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
