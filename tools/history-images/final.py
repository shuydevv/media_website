"""Итоговый выбор картинок периода: нормализация и лист на утверждение.
python -I final.py <era_dir> <choice.json> <out_png>
choice.json: {id: "cand/<file>" | "cand2/<file>" | "raw/<file>", ...}; пусто — картинки нет.
Горизонтальные (≥1.3) → 16:9 1280×720; почти квадратные (0.95–1.3) → квадрат 960×960;
вертикальные → обрезка до 16:9 (верхняя треть). Результат — <era_dir>/final/<id>.jpg."""
import json, sys, os, glob
from PIL import Image, ImageDraw, ImageFont, ImageOps

def load(p):
    im = ImageOps.exif_transpose(Image.open(p))
    if im.mode in ('RGBA', 'LA', 'P'):
        im = im.convert('RGBA'); bg = Image.new('RGB', im.size, 'white'); bg.paste(im, mask=im.split()[-1]); im = bg
    return im.convert('RGB')

def crop(im, r, bias):
    w, h = im.size
    if w / h > r:
        nw = int(h * r); x = (w - nw) // 2; return im.crop((x, 0, x + nw, h))
    nh = int(w / r); y = int((h - nh) * bias); return im.crop((0, y, w, y + nh))

era_dir, choice_file, out_png = sys.argv[1:4]
choice = json.load(open(choice_file, encoding='utf-8'))
meta = json.load(open(os.path.join(era_dir, 'meta.json'), encoding='utf-8'))
os.makedirs(os.path.join(era_dir, 'final'), exist_ok=True)
tiles = []
for iid in meta:
    src = choice.get(iid)
    if not src:
        tiles.append((iid, None, 'нет картинки')); continue
    path = glob.glob(os.path.join(era_dir, src + '*'))[0]
    im = load(path); r = im.width / im.height
    if r >= 1.3:
        out = crop(im, 16 / 9, 0.4).resize((1280, 720), Image.LANCZOS); kind = '16:9'
    elif r >= 0.95:
        out = crop(im, 1.0, 0.3).resize((960, 960), Image.LANCZOS); kind = 'квадрат'
    else:
        out = crop(im, 16 / 9, 0.25).resize((1280, 720), Image.LANCZOS); kind = '16:9, обрезана из вертикальной'
    out.save(os.path.join(era_dir, 'final', iid + '.jpg'), quality=85, optimize=True)
    tiles.append((iid, out, kind))

font = ImageFont.truetype('C:/Windows/Fonts/arial.ttf', 15)
small = ImageFont.truetype('C:/Windows/Fonts/arial.ttf', 12)
tw, th, cols = 320, 180, 4
sheet = Image.new('RGB', (cols * (tw + 10) + 10, ((len(tiles) + cols - 1) // cols) * (th + 44) + 10), 'white')
d = ImageDraw.Draw(sheet)
for n, (iid, im, kind) in enumerate(tiles):
    x = 10 + (n % cols) * (tw + 10); y = 10 + (n // cols) * (th + 44)
    if im is None:
        d.rectangle((x, y, x + tw, y + th), fill='#f3f3f3')
    elif im.width == im.height:
        t = im.resize((th, th), Image.LANCZOS); d.rectangle((x, y, x + tw, y + th), fill='#f3f3f3'); sheet.paste(t, (x + (tw - th) // 2, y))
    else:
        sheet.paste(im.resize((tw, th), Image.LANCZOS), (x, y))
    d.text((x, y + th + 4), f"{n + 1}. {meta[iid]['title']}"[:44], fill='black', font=font)
    d.text((x, y + th + 24), kind, fill='#777', font=small)
sheet.save(out_png); print(out_png, sheet.size)
