"""Кандидаты картинок для элемента тренажёра: все картинки статьи + поиск по Commons.
python -I candidates.py <era_dir> [ids...]
Берёт статьи из <era_dir>/meta.json (поле article). Пишет <era_dir>/cands.json и
скачивает миниатюры кандидатов в <era_dir>/cand/<id>-<n>.<ext>.

Правила (решение автора 29.10.2026): вертикальные нельзя — только горизонтальные
(в 16:9) или, если их нет, квадратные / обрезанные; советские можно (несвободные
помечаются); летописные миниатюры — только если больше ничего нет; памятники и
чёрно-белые — в конец (29.10.2026).
"""
import json, sys, os, re, io, time, urllib.parse, urllib.request, urllib.error
from PIL import Image, ImageStat

UA = 'PoltavskiyTrainer/0.1 (https://p-ege.ru; educational history trainer)'
RU = 'https://ru.wikipedia.org/w/api.php'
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
                print(f'  429, жду {wait} с', flush=True); time.sleep(wait); continue
            if e.code == 404:
                return None
            raise
        except Exception:
            time.sleep(5 * (attempt + 1))
    raise RuntimeError('fail ' + url)

def api(url, params):
    return fetch(url + '?' + urllib.parse.urlencode(dict(params, format='json', formatversion=2)))

JUNK = re.compile(r'(map|карта|locator|coat|герб|flag|флаг|icon|logo|signature|подпись|autograph|svg$|\.svg|seal|печать|'
                  r'emblem|эмблем|diagram|схема|scheme|stamp|марк[аи]|coin|монет|banknote|commons-logo|wiki|question|'
                  r'edit-|ambox|portal|symbol|disambig|red_pog|blank|pictogram)', re.I)
MINIATURE = re.compile(r'(facial|chronicle|лицев|летопис|radziv|радзив|kenigsberg|miniat|миниатюр|titul|титул|'
                       r'житие|sylvester|сильвестр|manuscript)', re.I)

MONUMENT = re.compile(r'(monument|памятник|statue|статуя|sculpt|скульпт|bust|бюст|memorial|мемориал|stele|стела|'
                      r'obelisk|обелиск|relief|рельеф|tomb|надгроб|grave|могил|plaque|доска)', re.I)

def is_bw(data):
    """Чёрно-белая / сепия: средняя насыщенность низкая."""
    try:
        im = Image.open(io.BytesIO(data)).convert('RGB'); im.thumbnail((200, 200))
        return ImageStat.Stat(im.convert('HSV')).mean[1] < 28
    except Exception:
        return False

def article_files(titles):
    out = {t: [] for t in titles}
    data = api(RU, {'action': 'query', 'titles': '|'.join(titles), 'prop': 'images', 'imlimit': 500, 'redirects': 1})
    for p in data['query']['pages']:
        for im in p.get('images', []):
            name = im['title'].split(':', 1)[1]
            if p['title'] in out:
                out[p['title']].append(name)
    return out

def commons_search(query, limit=8):
    data = api(COMMONS, {'action': 'query', 'list': 'search', 'srsearch': query, 'srnamespace': 6, 'srlimit': limit})
    if 'query' not in data:                                   # временная ошибка API — без поиска
        return []
    if 'query' not in data:                                   # временная ошибка API — без поиска
        return []
    return [h['title'].split(':', 1)[1] for h in data['query']['search']]

def infos(files, wiki):
    out = {}
    for k in range(0, len(files), 40):
        chunk = files[k:k + 40]
        data = api(wiki, {'action': 'query', 'titles': '|'.join('File:' + f for f in chunk), 'prop': 'imageinfo',
                          'iiprop': 'url|size|mime|extmetadata', 'iiurlwidth': 1280})
        q = data['query']
        back = {}
        for r in q.get('normalized', []):
            back[r['to']] = r['from'].split(':', 1)[1]
        for p in q['pages']:
            if 'imageinfo' not in p:
                continue
            name = back.get(p['title'], p['title'].split(':', 1)[1])
            ii = p['imageinfo'][0]; md = ii.get('extmetadata', {})
            val = lambda key: re.sub('<[^>]+>', '', md.get(key, {}).get('value', '')).strip()
            lic = val('LicenseShortName')
            nonfree = p.get('imagerepository') == 'local' or val('NonFree').lower() not in ('', 'false')
            out[name] = {'file': name, 'thumb': ii.get('thumburl'), 'page': ii.get('descriptionurl'),
                         'w': ii.get('width'), 'h': ii.get('height'), 'mime': ii.get('mime'),
                         'license': lic or ('несвободная (ru.wiki)' if nonfree else ''), 'nonfree': nonfree,
                         'artist': val('Artist')[:200], 'desc': val('ImageDescription')[:200]}
    return out

def rank(c):
    w, h = c['w'] or 0, c['h'] or 1
    r = w / h
    shape = 0 if r >= 1.3 else 1 if r >= 0.95 else 9          # 16:9-годные, квадратные, вертикальные
    text = c['file'] + ' ' + c['desc']
    mini = 1 if MINIATURE.search(text) else 0
    worse = (1 if MONUMENT.search(text) else 0) + (1 if c.get('bw') else 0)
    small = 1 if w < 900 else 0
    return (mini, worse, shape, small, -w)

def pick_top(cands, era_dir, sub, iid):
    """Скачать до 8 лучших, отметить ч/б и памятники, оставить 4 и сохранить в <era_dir>/<sub>/."""
    cands.sort(key=rank)
    pool = cands[:8]
    for c in pool:
        c['data'] = fetch(c['thumb'], binary=True)
        c['bw'] = bool(c['data']) and is_bw(c['data'])
        c['monument'] = bool(MONUMENT.search(c['file'] + ' ' + c['desc']))
        c['miniature'] = bool(MINIATURE.search(c['file'] + ' ' + c['desc']))
    pool.sort(key=rank)
    top = pool[:4]
    for n, c in enumerate(pool, 1):
        data = c.pop('data')
        if c in top and data:
            ext = os.path.splitext(urllib.parse.urlparse(c['thumb']).path)[1].lower() or '.jpg'
            path = os.path.join(era_dir, sub, f'{iid}-{top.index(c) + 1}{ext}')
            open(path, 'wb').write(data); c['local'] = path
    return top

def main():
    era_dir = sys.argv[1]; only = set(sys.argv[2:])
    meta = json.load(open(os.path.join(era_dir, 'meta.json'), encoding='utf-8'))
    ids = [i for i in meta if not only or i in only]
    titles = sorted({meta[i]['article'] for i in ids if meta[i].get('article')})
    files_by_article = {}
    for k in range(0, len(titles), 20):
        files_by_article.update(article_files(titles[k:k + 20]))

    os.makedirs(os.path.join(era_dir, 'cand'), exist_ok=True)
    result = {}
    for iid in ids:
        m = meta[iid]
        names = [f for f in files_by_article.get(m.get('article'), []) if not JUNK.search(f)]
        names += [f for f in commons_search(m['title'] + ' картина') if not JUNK.search(f) and f not in names]
        inf = infos(names, RU) if names else {}
        cands = [c for c in inf.values() if c['thumb'] and c['mime'] in ('image/jpeg', 'image/png', 'image/webp')
                 and (c['w'] or 0) >= 500 and (c['w'] or 0) / (c['h'] or 1) >= 0.95]
        top = pick_top(cands, era_dir, 'cand', iid)
        result[iid] = {'title': m['title'], 'article': m.get('article'), 'cands': top, 'checked': len(names)}
        print(iid, '|', len(names), 'файлов →', [f"{c['w']}x{c['h']}{' мини' if c['miniature'] else ''}{' памятн' if c['monument'] else ''}{' ч/б' if c['bw'] else ''}{' НЕСВОБ' if c['nonfree'] else ''}" for c in top], flush=True)
    path = os.path.join(era_dir, 'cands.json')
    old = json.load(open(path, encoding='utf-8')) if os.path.exists(path) else {}
    old.update(result)
    json.dump(old, open(path, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)

if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
if __name__ == "__main__":
    main()
