"""The category icon set: one drawing a key in src/icons/<key>.svg, and its name in three languages
(staff choose an icon by name in the back office; the website draws it without words).

A drawing is a plain 48x48 SVG of flat shapes, checked by `read_icon()`: only path, circle,
ellipse, rect, line and polygon, with their geometry and paint (fill, stroke, opacity), each
colour a hex value. No groups, text, links, styles, scripts, gradients or images: the API and
both front ends draw the shapes one by one, never as markup. A designer's file passes once its
groups and transforms are flattened (for example with svgo, or "Outline stroke" and "Flatten" in
Figma) and its gradients are replaced by flat colours.

The list's order is the order staff see them in. Sinhala and Tamil names need a native review.
"""
import re
import xml.etree.ElementTree as ET
from pathlib import Path

ICON_LABELS = {
    "car": ("Car", "මෝටර් රථය", "கார்"),
    "motorbike": ("Motorbike", "යතුරුපැදිය", "மோட்டார் சைக்கிள்"),
    "house": ("House", "නිවස", "வீடு"),
    "building": ("Building", "ගොඩනැගිල්ල", "கட்டிடம்"),
    "mobile": ("Mobile phone", "ජංගම දුරකථනය", "கைபேசி"),
    "monitor": ("Computer screen", "පරිගණක තිරය", "கணினித் திரை"),
    "laptop": ("Laptop", "ලැප්ටොප් පරිගණකය", "மடிக்கணினி"),
    "camera": ("Camera", "කැමරාව", "கேமரா"),
    "sofa": ("Sofa", "සෝෆාව", "சோபா"),
    "shirt": ("T-shirt", "ටී ෂර්ට් එක", "டி-சட்டை"),
    "cricket": ("Cricket bat and ball", "ක්‍රිකට් පිත්ත සහ පන්දුව", "கிரிக்கெட் மட்டையும் பந்தும்"),
    "guitar": ("Guitar", "ගිටාරය", "கிட்டார்"),
    "stroller": ("Baby pram", "ළදරු කරත්තය", "குழந்தை தள்ளுவண்டி"),
    "briefcase": ("Briefcase", "ලිපි බෑගය", "கைப்பெட்டி"),
    "sprout": ("Seedling", "පැළය", "நாற்று"),
    "dog": ("Dog", "බල්ලා", "நாய்"),
    "cap": ("Graduation cap and books", "උපාධි තොප්පිය සහ පොත්", "பட்டமளிப்புத் தொப்பியும் புத்தகங்களும்"),
    "tools": ("Toolbox", "මෙවලම් පෙට්ටිය", "கருவிப் பெட்டி"),
    "idCard": ("ID card", "හැඳුනුම්පත", "அடையாள அட்டை"),
    "box": ("Parcel", "පාර්සලය", "பொதி"),
    "tag": ("Price tag", "මිල ටැගය", "விலைச் சீட்டு"),
}

VIEW_BOX = "0 0 48 48"
SVG_NS = "{http://www.w3.org/2000/svg}"

GEOMETRY = {
    "path": ("d",),
    "circle": ("cx", "cy", "r"),
    "ellipse": ("cx", "cy", "rx", "ry"),
    "rect": ("x", "y", "width", "height", "rx", "ry"),
    "line": ("x1", "y1", "x2", "y2"),
    "polygon": ("points",),
}
PAINT = ("fill", "stroke", "stroke-width", "stroke-linecap", "stroke-linejoin", "opacity", "fill-opacity", "stroke-opacity", "fill-rule")

NUMBER = re.compile(r"-?(\d+(\.\d*)?|\.\d+)")
COLOUR = re.compile(r"#[0-9a-f]{3}|#[0-9a-f]{6}|none")
PATH_DATA = re.compile(r"[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]+")
POINTS = re.compile(r"[0-9eE.,\s+-]+")
KEYWORDS = {
    "stroke-linecap": {"butt", "round", "square"},
    "stroke-linejoin": {"miter", "round", "bevel"},
    "fill-rule": {"nonzero", "evenodd"},
}


def _value(name, value):
    """The attribute's value if it is allowed, else None."""
    value = value.strip()
    if name in ("fill", "stroke"):
        value = value.lower()
        return value if COLOUR.fullmatch(value) else None
    if name in KEYWORDS:
        return value if value in KEYWORDS[name] else None
    if name == "d":
        return " ".join(value.split()) if PATH_DATA.fullmatch(value) else None
    if name == "points":
        return " ".join(value.split()) if POINTS.fullmatch(value) else None
    return value if NUMBER.fullmatch(value) else None


def read_icon(path: Path):
    """The drawing's shapes, as [{"el": "path", "d": ..., "fill": ...}], and a list of problems."""
    problems = []
    try:
        root = ET.parse(path).getroot()
    except ET.ParseError as e:
        return [], [f"not valid XML ({e})"]
    if root.tag != f"{SVG_NS}svg":
        return [], ["the root is not an <svg> in the SVG namespace"]
    if " ".join(root.get("viewBox", "").split()) != VIEW_BOX:
        problems.append(f'viewBox must be "{VIEW_BOX}"')
    for name in root.attrib:
        if name not in ("viewBox", "width", "height"):
            problems.append(f"<svg> attribute {name} is not allowed")
    if (root.text or "").strip():
        problems.append("text inside <svg>")

    shapes = []
    for child in root:
        tag = child.tag.removeprefix(SVG_NS)
        if tag not in GEOMETRY:
            problems.append(f"<{tag}> is not allowed (only {', '.join(GEOMETRY)})")
            continue
        if len(child) or (child.text or "").strip():
            problems.append(f"<{tag}> has content")
        shape = {"el": tag}
        for name, raw in child.attrib.items():
            if name not in GEOMETRY[tag] and name not in PAINT:
                problems.append(f"<{tag}> attribute {name} is not allowed")
                continue
            value = _value(name, raw)
            if value is None:
                problems.append(f'<{tag}> {name}="{raw}" is not an allowed value')
                continue
            shape[name] = value
        if not any(name in shape for name in GEOMETRY[tag]):
            problems.append(f"<{tag}> has no geometry")
        shapes.append(shape)
    if not shapes:
        problems.append("no shapes")
    return shapes, problems
