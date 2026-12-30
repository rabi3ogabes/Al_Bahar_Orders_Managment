"""Category artwork: three framed product photos on a soft studio backdrop.

usage: python3 -I category_art.py <spec.json> <src dir> <out dir> [--preview]
spec: {slug: {"tint": "#RRGGBB", "items": [file, file, file]}} (center item second)
Product photos are on near-white; they are multiplied onto the backdrop, so their white turns into the backdrop
and the bottles keep their own colours and soft shadows.
"""
import json, sys, os
from PIL import Image, ImageChops, ImageFilter, ImageDraw

W, H = 1200, 1500
BASE = 0.715          # where the products stand (fraction of height); the tile's caption gradient sits below
CENTER_H, SIDE_H = 0.50, 0.40
GAP = 0.035

def hex2rgb(h):
    h = h.lstrip('#'); return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))

def backdrop(tint):
    r, g, b = hex2rgb(tint)
    # vertical sweep: a touch lighter at the top, a touch deeper at the floor
    top = tuple(min(255, int(c + (255 - c) * 0.45)) for c in (r, g, b))
    bottom = tuple(int(c * 0.965) for c in (r, g, b))
    grad = Image.new('RGB', (1, H))
    for y in range(H):
        t = y / (H - 1)
        grad.putpixel((0, y), tuple(int(top[i] + (bottom[i] - top[i]) * t) for i in range(3)))
    bg = grad.resize((W, H))
    # soft light pool behind the products
    glow = Image.new('L', (W, H), 0)
    ImageDraw.Draw(glow).ellipse((W * 0.08, H * 0.12, W * 0.92, H * 0.78), fill=150)
    glow = glow.filter(ImageFilter.GaussianBlur(160))
    return Image.composite(Image.new('RGB', (W, H), (255, 255, 255)), bg, glow.point(lambda v: int(v * 0.55)))

def cutout(path, thr=20):
    im = Image.open(path).convert('RGB')
    w, h = im.size
    # the photo's own background: median of the border
    border = [im.getpixel((x, 2)) for x in range(0, w, 7)] + [im.getpixel((x, h - 3)) for x in range(0, w, 7)]
    bgc = tuple(sorted(p[i] for p in border)[len(border) // 2] for i in range(3))
    diff = ImageChops.difference(im, Image.new('RGB', (w, h), bgc)).convert('L').point(lambda v: 255 if v > thr else 0)
    box = diff.getbbox()
    pad = int(max(w, h) * 0.01)
    box = (max(0, box[0] - pad), max(0, box[1] - pad), min(w, box[2] + pad), min(h, box[3] + pad))
    # lift the photo's background to pure white so multiplying leaves no box
    lift = tuple(255 / max(1, c) for c in bgc)
    im = im.point(lambda v, i=[0]: v)  # copy
    r, g, b = im.split()
    r = r.point(lambda v: min(255, int(v * lift[0]))); g = g.point(lambda v: min(255, int(v * lift[1]))); b = b.point(lambda v: min(255, int(v * lift[2])))
    return Image.merge('RGB', (r, g, b)).crop(box)

def compose(tint, files):
    canvas = backdrop(tint)
    imgs = [cutout(f) for f in files]
    heights = [SIDE_H, CENTER_H, SIDE_H] if len(imgs) == 3 else [CENTER_H] * len(imgs)
    scaled = []
    for im, hf in zip(imgs, heights):
        th = int(H * hf); tw = int(im.width * th / im.height)
        scaled.append(im.resize((tw, th), Image.LANCZOS))
    total = sum(s.width for s in scaled) + int(W * GAP) * (len(scaled) - 1)
    if total > W * 0.9:
        k = W * 0.9 / total
        scaled = [s.resize((int(s.width * k), int(s.height * k)), Image.LANCZOS) for s in scaled]
        total = sum(s.width for s in scaled) + int(W * GAP * k) * (len(scaled) - 1)
        gap = int(W * GAP * k)
    else:
        gap = int(W * GAP)
    x = (W - total) // 2
    base = int(H * BASE)
    # contact shadows first
    shadow = Image.new('L', (W, H), 0)
    d = ImageDraw.Draw(shadow)
    xs = []
    for s in scaled:
        xs.append(x)
        d.ellipse((x + s.width * 0.08, base - s.width * 0.05, x + s.width * 0.92, base + s.width * 0.07), fill=90)
        x += s.width + gap
    shadow = shadow.filter(ImageFilter.GaussianBlur(22))
    canvas = ImageChops.multiply(canvas, Image.merge('RGB', [shadow.point(lambda v: 255 - int(v * 0.55))] * 3))
    layer = Image.new('RGB', (W, H), (255, 255, 255))
    for s, x0 in zip(scaled, xs):
        layer.paste(s, (x0, base - s.height))
    return ImageChops.multiply(canvas, layer)

if __name__ == '__main__':
    spec_path, src, out = sys.argv[1:4]
    spec = json.load(open(spec_path))
    for slug, c in spec.items():
        img = compose(c['tint'], [os.path.join(src, f) for f in c['items']])
        img.save(os.path.join(out, f'{slug}.webp'), 'WEBP', quality=86, method=6)
        if '--preview' in sys.argv:
            img.resize((480, 600), Image.LANCZOS).save(os.path.join(out, f'{slug}-preview.jpg'), quality=85)
        print(slug, os.path.getsize(os.path.join(out, f'{slug}.webp')) // 1024, 'KB')
