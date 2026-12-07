"""Главные картинки статей русской Википедии для элементов тренажёра дат.
python -I fetch.py <events_base.json> <out_dir> <era> [overrides.json]
Запросы пачками (до 50 статей), с уважением к 429/Retry-After.
Миниатюры 1280px — в out_dir/raw, метаданные — out_dir/meta.json.
"""
import json, sys, os, re, time, urllib.parse, urllib.request, urllib.error

UA = 'PoltavskiyTrainer/0.1 (https://p-ege.ru; educational history trainer)'
API = 'https://ru.wikipedia.org/w/api.php'
COMMONS = 'https://commons.wikimedia.org/w/api.php'

def fetch(url, binary=False):
    req = urllib.request.Request(url, headers={'User-Agent': UA})
    for attempt in range(6):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                data = r.read()
                time.sleep(1.0)
                return data if binary else json.loads(data)
        except urllib.error.HTTPError as e:
            if e.code == 429:
                wait = int(e.headers.get('Retry-After') or 30) + 2
                print(f'  429, жду {wait} с', flush=True)
                time.sleep(wait)
                continue
            raise
        except Exception:
            time.sleep(5 * (attempt + 1))
    raise RuntimeError('fail ' + url)

def api(url, params):
    return fetch(url + '?' + urllib.parse.urlencode(dict(params, format='json', formatversion=2)))

def page_images(titles):
    """title => (статья, файл) пачкой; редиректы учитываются."""
    data = api(API, {'action': 'query', 'titles': '|'.join(titles), 'redirects': 1,
                     'prop': 'pageimages', 'piprop': 'name', 'pilicense': 'free'})
    q = data['query']
    alias = {}
    for k in ('normalized', 'redirects'):
        for r in q.get(k, []):
            alias[r['from']] = r['to']
    pages = {p['title']: p for p in q['pages']}
    out = {}
    for t in titles:
        cur = t
        while cur in alias:
            cur = alias[cur]
        p = pages.get(cur)
        out[t] = (None, None) if (not p or p.get('missing')) else (p['title'], p.get('pageimage'))
    return out

def search(query):
    data = api(API, {'action': 'query', 'list': 'search', 'srsearch': query, 'srlimit': 1})
    hits = data['query']['search']
    return hits[0]['title'] if hits else None

def infos(files):
    data = api(COMMONS, {'action': 'query', 'titles': '|'.join('File:' + f for f in files), 'prop': 'imageinfo',
                         'iiprop': 'url|extmetadata|size', 'iiurlwidth': 1280})
    q = data['query']
    alias = {r['from']: r['to'] for r in q.get('normalized', [])}
    pages = {p['title']: p for p in q['pages']}
    out = {}
    for f in files:
        key = 'File:' + f
        p = pages.get(alias.get(key, key))
        if not p or 'imageinfo' not in p:
            out[f] = None
            continue
        ii = p['imageinfo'][0]
        md = ii.get('extmetadata', {})
        val = lambda k: re.sub('<[^>]+>', '', md.get(k, {}).get('value', '')).strip()
        out[f] = {
            'thumb': ii.get('thumburl'), 'page': ii.get('descriptionurl'),
            'license': val('LicenseShortName'), 'artist': val('Artist')[:200],
            'nonfree': val('NonFree'), 'w': ii.get('width'), 'h': ii.get('height'),
        }
    return out

def free(lic, nonfree):
    if nonfree and nonfree.lower() not in ('', 'false'):
        return False
    l = lic.lower()
    return any(k in l for k in ('public domain', 'pd', 'cc0', 'cc by', 'cc-by', 'gfdl', 'attribution'))

def main():
    base, out, era = sys.argv[1], sys.argv[2], int(sys.argv[3])
    overrides = json.load(open(sys.argv[4], encoding='utf-8')) if len(sys.argv) > 4 else {}
    d = json.load(open(base, encoding='utf-8'))
    items = [dict(e, kind='event') for e in d['events']] + [dict(r, kind='reign') for r in d['reigns']]
    items = [i for i in items if i['era'] == era]
    os.makedirs(os.path.join(out, 'raw'), exist_ok=True)

    wanted = {i['id']: overrides.get(i['id'], i['title']) for i in items}
    found = page_images(list(dict.fromkeys(wanted.values())))
    for iid, t in wanted.items():
        if found[t][0] is None:
            s = search(t)
            if s:
                found[t] = page_images([s])[s]
    files = sorted({found[t][1] for t in wanted.values() if found[t][1]})
    inf = infos(files) if files else {}

    meta = {}
    for i in items:
        art, img = found[wanted[i['id']]]
        rec = {'title': i['title'], 'article': art, 'file': img}
        if not img:
            rec['skip'] = 'у статьи нет свободной картинки'
        elif inf.get(img) is None:
            rec['skip'] = 'файл не на Commons'
        else:
            rec.update(inf[img])
            if not free(rec['license'], rec['nonfree']):
                rec['skip'] = 'лицензия: ' + rec['license']
            elif rec['thumb']:
                ext = os.path.splitext(urllib.parse.urlparse(rec['thumb']).path)[1].lower() or '.jpg'
                path = os.path.join(out, 'raw', i['id'] + ext)
                open(path, 'wb').write(fetch(rec['thumb'], binary=True))
                rec['local'] = path
        meta[i['id']] = rec
    json.dump(meta, open(os.path.join(out, 'meta.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    sys.stdout.reconfigure(encoding='utf-8')
    for k, v in meta.items():
        print(k, '|', v.get('article'), '|', v.get('file'), '|', v.get('license'), f"{v.get('w')}x{v.get('h')}", '|', v.get('skip', 'ok'))

main()
