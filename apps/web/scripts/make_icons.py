"""Draws Marketeka's app icons (K-4-23) from one set of shapes: a white "M" on the brand's deep navy (D24).

Writes public/icons/: icon.svg (any size), icon-192.png and icon-512.png (rounded, for the install
prompt and the home screen), icon-maskable-512.png (full bleed, the mark inside the 80% safe zone,
for Android's shaped icons) and apple-touch-icon.png (180 px, iPhone home screens); and the
browser tab's src/app/favicon.ico (16, 32 and 48 px).

Usage: python -X utf8 scripts/make_icons.py   (needs Pillow; run again only when the mark changes)
"""
from pathlib import Path

from PIL import Image, ImageDraw

OUT = Path(__file__).resolve().parent.parent / "public" / "icons"
# The browser tab's icon, served by Next.js from the app folder.
FAVICON = Path(__file__).resolve().parent.parent / "src" / "app" / "favicon.ico"
NAVY = "#111032"
WHITE = "#ffffff"

# The "M" on a 512 grid, centred: two stems and the V between them, as one shape.
M = [(128, 392), (128, 120), (206, 120), (256, 214), (306, 120), (384, 120), (384, 392), (312, 392), (312, 256), (276, 326), (236, 326), (200, 256), (200, 392)]
SHAPES = [M]


def scaled(shape, size, inset=0.0):
    """The shape on a `size` grid; `inset` shrinks the mark towards the centre (maskable safe zone)."""
    factor = size / 512 * (1 - inset)
    offset = size * inset / 2
    return [(x * factor + offset, y * factor + offset) for x, y in shape]


def png(size, path, rounded=True, inset=0.0):
    scale = 4  # draw large, then shrink, for smooth edges
    big = size * scale
    image = Image.new("RGBA", (big, big), (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    if rounded:
        draw.rounded_rectangle([0, 0, big - 1, big - 1], radius=int(big * 0.22), fill=NAVY)
    else:
        draw.rectangle([0, 0, big, big], fill=NAVY)
    for shape in SHAPES:
        draw.polygon(scaled(shape, big, inset), fill=WHITE)
    image.resize((size, size), Image.LANCZOS).save(path, optimize=True)


def svg(path):
    polygons = "".join(f'<polygon points="{" ".join(f"{x},{y}" for x, y in shape)}" fill="{WHITE}"/>' for shape in SHAPES)
    path.write_text(
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect width="512" height="512" rx="112" fill="{NAVY}"/>{polygons}</svg>\n',
        encoding="utf-8",
        newline="\n",
    )


if __name__ == "__main__":
    OUT.mkdir(parents=True, exist_ok=True)
    svg(OUT / "icon.svg")
    png(192, OUT / "icon-192.png")
    png(512, OUT / "icon-512.png")
    png(512, OUT / "icon-maskable-512.png", rounded=False, inset=0.2)
    # iPhones round the corners themselves.
    png(180, OUT / "apple-touch-icon.png", rounded=False)
    # Browser tabs: 16, 32 and 48 px in one file, from the rounded 512 px icon.
    Image.open(OUT / "icon-512.png").save(FAVICON, sizes=[(16, 16), (32, 32), (48, 48)])
    print("wrote", ", ".join(sorted(p.name for p in OUT.iterdir())), "and", FAVICON.name)
