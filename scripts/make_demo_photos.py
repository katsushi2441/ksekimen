#!/usr/bin/env python3
"""デモの見本写真（イラスト）を作る: /usr/bin/python3 scripts/make_demo_photos.py → demo/demo_seed/photos/*.png
実物の写真ではなく、部位の見分けがつくだけの絵。左上に「見本（イラスト）」と入れる。"""
import pathlib, random
from PIL import Image, ImageDraw, ImageFont
ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "demo" / "demo_seed" / "photos"; OUT.mkdir(parents=True, exist_ok=True)
F = ImageFont.truetype("/usr/share/fonts/opentype/noto/NotoSansCJK-Bold.ttc", 26)
W, H = 640, 420
random.seed(7)

def label(im, text):
    d = ImageDraw.Draw(im); d.rectangle([0, 0, W, 44], fill=(255, 255, 255)); d.text((14, 6), "見本（イラスト）　" + text, font=F, fill=(90, 50, 12))

def roof():
    im = Image.new("RGB", (W, H), (120, 128, 134)); d = ImageDraw.Draw(im)
    for y in range(60, H, 46):
        off = 0 if (y // 46) % 2 else 60
        for x in range(-off, W, 120):
            d.rectangle([x + 2, y, x + 116, y + 42], fill=(92, 98, 104), outline=(60, 64, 68), width=3)
    label(im, "屋根 化粧スレート"); return im

def floor():
    im = Image.new("RGB", (W, H), (210, 204, 190)); d = ImageDraw.Draw(im)
    for y in range(44, H, 75):
        for x in range(0, W, 75):
            c = random.choice([(222, 216, 200), (204, 196, 180), (214, 208, 194)])
            d.rectangle([x, y, x + 73, y + 73], fill=c, outline=(160, 150, 135), width=2)
    d.rectangle([380, 250, 470, 330], outline=(200, 40, 40), width=6); d.text((372, 334), "採取 No.1", font=F, fill=(200, 40, 40))
    label(im, "1階 台所 床 ビニル床タイル"); return im

def beam():
    im = Image.new("RGB", (W, H), (180, 182, 184)); d = ImageDraw.Draw(im)
    d.rectangle([0, 120, W, 260], fill=(214, 210, 198))
    for _ in range(2600):
        x, y = random.randint(0, W), random.randint(120, 260); r = random.randint(1, 4)
        g = random.randint(190, 240); d.ellipse([x, y, x + r, y + r], fill=(g, g - 4, g - 14))
    d.rectangle([0, 260, W, H], fill=(150, 152, 156))
    label(im, "3階 機械室 梁 吹付け材"); return im

def siding():
    im = Image.new("RGB", (W, H), (226, 220, 206)); d = ImageDraw.Draw(im)
    for y in range(44, H, 38):
        d.line([0, y, W, y], fill=(170, 160, 140), width=4)
        for x in range(random.randint(0, 80), W, 160): d.line([x, y, x, y + 38], fill=(190, 182, 164), width=2)
    label(im, "外壁 窯業系サイディング"); return im

for name, fn in (("roof", roof), ("floor", floor), ("beam", beam), ("siding", siding)):
    p = OUT / f"{name}.png"; fn().save(p, optimize=True); print(p, p.stat().st_size)
