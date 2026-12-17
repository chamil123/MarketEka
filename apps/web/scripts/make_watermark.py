"""Draws the Marketeka mark stamped on ad photos (D27): the name in the site's heading font (D22),
white with a soft dark shadow so that it reads on light and dark photos alike, on a transparent
background. The API's worker scales it to each photo and lays it over the centre at a chosen
opacity (apps/api/config/media.php `watermark`, App\\Shared\\Media\\Watermark).

Writes apps/api/resources/media/watermark.png.

Usage: python -X utf8 scripts/make_watermark.py   (needs Pillow, fontTools and brotli: the font is
the website's woff2 file. Run again only when the name or the font changes.)
"""
from io import BytesIO
from pathlib import Path

from fontTools.ttLib import TTFont
from PIL import Image, ImageDraw, ImageFilter, ImageFont

FONT = Path(__file__).resolve().parent.parent / "src" / "fonts" / "plus-jakarta-sans-latin-800-normal.woff2"
OUT = Path(__file__).resolve().parents[3] / "apps" / "api" / "resources" / "media" / "watermark.png"
WORD = "Marketeka"
# Drawn large, so that the worker only ever shrinks it.
SIZE = 360
SHADOW_BLUR = 14
SHADOW_ALPHA = 150
PADDING = 48


def truetype() -> ImageFont.FreeTypeFont:
    """The website's woff2 font as plain TrueType, in memory, which Pillow can draw with."""
    font = TTFont(str(FONT))
    font.flavor = None
    buffer = BytesIO()
    font.save(buffer)
    buffer.seek(0)
    return ImageFont.truetype(buffer, SIZE)


if __name__ == "__main__":
    font = truetype()
    left, top, right, bottom = font.getbbox(WORD)
    width = right - left + 2 * PADDING
    height = bottom - top + 2 * PADDING
    origin = (PADDING - left, PADDING - top)

    shadow = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    ImageDraw.Draw(shadow).text(origin, WORD, font=font, fill=(0, 0, 0, SHADOW_ALPHA))
    shadow = shadow.filter(ImageFilter.GaussianBlur(SHADOW_BLUR))

    word = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    ImageDraw.Draw(word).text(origin, WORD, font=font, fill=(255, 255, 255, 255))

    mark = Image.alpha_composite(shadow, word)
    OUT.parent.mkdir(parents=True, exist_ok=True)
    mark.save(OUT, optimize=True)
    print("wrote", OUT, mark.size)
