"""Лист кандидатов: строка на элемент, до 4 вариантов, каждый обрезан к 16:9
(квадратные — к квадрату). python -I candsheet.py <era_dir> <out_prefix> [rows_per_sheet]"""
import json, sys, os
from PIL import Image, ImageDraw, ImageFont, ImageOps

def load(p):
    im = ImageOps.exif_transpose(Image.open(p))
    if im.mode in ('RGBA', 'LA', 'P'):
        im = im.convert('RGBA'); bg = Image.new('RGB', im.size, 'white'); bg.paste(im, mask=im.split()[-1]); im = bg
    return im.convert('RGB')

def fit(im, r, tw, th):
    w, h = im.size
    if w / h > r:
        nw = int(h * r); x = (w - nw) // 2; im = im.crop((x, 0, x + nw, h))
    else:
        nh = int(w / r); y = int((h - nh) * 0.3); im = im.crop((0, y, w, y + nh))
    return im.resize((tw, th), Image.LANCZOS)

era_dir, prefix = sys.argv[1], sys.argv[2]
per = int(sys.argv[3]) if len(sys.argv) > 3 else 14
cands = json.load(open(os.path.join(era_dir, 'cands.json'), encoding='utf-8'))
font = ImageFont.truetype('C:/Windows/Fonts/arial.ttf', 15)
small = ImageFont.truetype('C:/Windows/Fonts/arial.ttf', 11)
tw, th, label_w = 256, 144, 170
ids = list(cands)
for s in range(0, len(ids), per):
    chunk = ids[s:s + per]
    sheet = Image.new('RGB', (label_w + 4 * (tw + 6) + 10, len(chunk) * (th + 26) + 10), 'white')
    d = ImageDraw.Draw(sheet)
    for row, iid in enumerate(chunk):
        y = 5 + row * (th + 26)
        c = cands[iid]
        words, line, lines = c['title'].split(), '', []
        for wd in words:
            if len(line + ' ' + wd) > 20: lines.append(line); line = wd
            else: line = (line + ' ' + wd).strip()
        lines.append(line)
        d.text((5, y + 4), f"{s + row + 1}.", fill='black', font=font)
        for k, l in enumerate(lines[:5]):
            d.text((5, y + 24 + k * 18), l, fill='black', font=font)
        for n, cand in enumerate(c['cands']):
            x = label_w + n * (tw + 6)
            if not cand.get('local'):
                continue
            im = load(cand['local'])
            square = im.width / im.height < 1.3
            t = fit(im, 1.0, th, th) if square else fit(im, 16 / 9, tw, th)
            sheet.paste(t, (x, y))
            tag = f"{n + 1}" + (' квадрат' if square else '') + (' мини' if cand.get('miniature') else '') + (' НЕСВОБ' if cand.get('nonfree') else '')
            d.text((x + 4, y + 3), tag, fill='yellow', font=font, stroke_width=2, stroke_fill='black')
            d.text((x, y + th + 3), cand['file'][:44], fill='#555', font=small)
        if not c['cands']:
            d.text((label_w, y + 60), 'нет подходящих (горизонтальных/квадратных)', fill='#a00', font=font)
    out = f"{prefix}-{s // per + 1}.png"
    sheet.save(out); print(out, sheet.size)
