"""Builds catalogue v1 (backlog K-0-12) from src/ and checks it.

Outputs
  out/categories.csv, out/attributes.csv, out/options.csv,
  out/category_fields.csv, out/units.csv   seed tables for K-1-19 / K-1-20
                                            (attributes.vision_prompt and options.implies: D29,
                                            the details suggested from photos)
  out/catalogue.json                        the same, nested
  out/synonyms.json                         the search synonym dictionary's first lists (K-3-04)
  out/icons.json                            the category icon set: names and checked drawings (src/icons.py)
  Marketeka-catalogue-v1-review.xlsx         workbook for native-speaker and product review

Usage: python build.py            (exits non-zero if a check fails)
"""
import csv
import json
import re
import sys
import unicodedata
from collections import Counter, defaultdict
from datetime import date
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation

sys.path.insert(0, str(Path(__file__).parent / "src"))
from brands import BRANDS, MODEL_ATTR, OTHER_MODEL  # noqa: E402
from categories import CATEGORIES, ICONS, SAFETY_NOTICES, SETS  # noqa: E402
from defaults import IMPLIES  # noqa: E402
from fields import ATTRIBUTES, OPTIONS, UNITS  # noqa: E402
from icons import ICON_LABELS, VIEW_BOX, read_icon  # noqa: E402
from synonyms import SCOPES, SYNONYMS  # noqa: E402

VERSION = "1.0-draft"
TODAY = date.today().isoformat()
ROOT = Path(__file__).parent
OUT = ROOT / "out"
AD_TYPES = ["sell", "rent", "wanted", "service", "job"]
SINHALA = re.compile(r"[඀-෿]")
TAMIL = re.compile(r"[஀-௿]")
KEY = re.compile(r"^[a-z0-9_]+$")

errors, warnings = [], []


def err(msg):
    errors.append(msg)


def warn(msg):
    warnings.append(msg)


def slug(s):
    return re.sub(r"[^a-z0-9]+", "_", s.lower()).strip("_")


def check_text(where, en, si, ta):
    for lang, s in (("en", en), ("si", si), ("ta", ta)):
        if not s or not s.strip():
            err(f"{where}: empty {lang} text")
            continue
        if unicodedata.normalize("NFC", s) != s:
            err(f"{where}: {lang} text is not NFC-normalised")
    if si and TAMIL.search(si):
        err(f"{where}: Tamil letters in the Sinhala text")
    if ta and SINHALA.search(ta):
        err(f"{where}: Sinhala letters in the Tamil text")
    if ta and re.search(r"[‌‍]", ta):
        err(f"{where}: zero-width joiner in the Tamil text")
    if si:
        # ZWJ is legitimate in Sinhala only straight after the virama (yansaya, rakaransaya, touching letters)
        for m in re.finditer("‍", si):
            if m.start() == 0 or si[m.start() - 1] != "්":
                err(f"{where}: zero-width joiner not after ් in the Sinhala text")
        if re.search("‌", si):
            err(f"{where}: zero-width non-joiner in the Sinhala text")
    latin_only = lambda s: not SINHALA.search(s) and not TAMIL.search(s)  # noqa: E731
    return (latin_only(si), latin_only(ta))


# ---------------------------------------------------------------- units
units = {}
for key, label, dim, factor in UNITS:
    units[key] = dict(key=key, label=label, dimension=dim, factor=factor)
    check_text(f"unit {key}", *label)

# ---------------------------------------------------------------- attributes and options
attrs = {}
for a in ATTRIBUTES:
    if a["key"] in attrs:
        err(f"attribute {a['key']}: duplicate key")
    if not KEY.match(a["key"]):
        err(f"attribute {a['key']}: key must be lower_snake_case")
    attrs[a["key"]] = a
    check_text(f"attribute {a['key']} label", *a["label"])
    if a.get("help"):
        check_text(f"attribute {a['key']} help", *a["help"])
    for u in ([a["unit"]] if a.get("unit") else []) + a.get("units", []):
        if u not in units:
            err(f"attribute {a['key']}: unknown unit {u}")

options = defaultdict(list)  # attribute -> list of dict(key, label, parent, translate)
for attr_key, opts in OPTIONS.items():
    if attr_key not in attrs:
        err(f"options for unknown attribute {attr_key}")
    for k, label in opts:
        options[attr_key].append(dict(key=k, label=label, parent=None, translate=True))

for brand_attr, brands in BRANDS.items():
    if brand_attr not in attrs:
        err(f"brands for unknown attribute {brand_attr}")
    model_attr = MODEL_ATTR.get(brand_attr)
    for bkey, name, models in brands:
        label = (name, name, name)
        if bkey == "other":
            label = ("Other", "වෙනත්", "பிற")
        options[brand_attr].append(dict(key=bkey, label=label, parent=None, translate=bkey == "other"))
        if model_attr and models is not None:
            for m in models:
                options[model_attr].append(dict(key=f"{bkey}_{slug(m)}", label=(m, m, m), parent=bkey, translate=False))
            options[model_attr].append(dict(key=f"{bkey}_other", label=OTHER_MODEL, parent=bkey, translate=True))
        elif model_attr and models is None and bkey != "other":
            err(f"{brand_attr} {bkey}: dependent model list missing (use [] for none)")

for attr_key, opts in options.items():
    seen = Counter(o["key"] for o in opts)
    for k, n in seen.items():
        if n > 1:
            err(f"attribute {attr_key}: duplicate option key {k}")
        if not KEY.match(k):
            err(f"attribute {attr_key}: option key '{k}' must be lower_snake_case")
    for o in opts:
        if o["translate"]:
            check_text(f"option {attr_key}.{o['key']}", *o["label"])

for a in attrs.values():
    has = bool(options.get(a["key"]))
    if a["type"] in ("select", "multiselect", "dependent_select") and not has:
        err(f"attribute {a['key']}: type {a['type']} but no options")
    if a["type"] not in ("select", "multiselect", "dependent_select") and has:
        err(f"attribute {a['key']}: options given but type is {a['type']}")
    if a["type"] == "dependent_select":
        parent = a.get("depends_on")
        if parent not in attrs:
            err(f"attribute {a['key']}: depends_on {parent} does not exist")
        parent_keys = {o["key"] for o in options.get(parent, [])}
        for o in options.get(a["key"], []):
            if o["parent"] not in parent_keys:
                err(f"option {a['key']}.{o['key']}: parent {o['parent']} is not an option of {parent}")
    for vk, vals in (a.get("visible_when") or {}).items():
        if vk not in attrs:
            err(f"attribute {a['key']}: visible_when refers to unknown {vk}")
        for v in vals:
            if v not in {o["key"] for o in options.get(vk, [])}:
                err(f"attribute {a['key']}: visible_when value {vk}={v} is not an option")
    # the photo reader's sentence (D29): English, one "{}" for the option's name, fits the column
    vision = a.get("vision")
    if vision is not None:
        where = f"attribute {a['key']} vision"
        if a["type"] not in ("select", "dependent_select"):
            err(f"{where}: only select fields are read from photos, {a['key']} is {a['type']}")
        if a.get("private") or a.get("fixed"):
            err(f"{where}: a private or fixed field is never read from photos")
        if not vision.isascii() or vision.count("{}") != 1 or vision.replace("{}", "").count("{") or "}" in vision.replace("{}", ""):
            err(f"{where}: an English sentence with exactly one {{}} where the option's name goes")
        if len(vision) > 120:
            err(f"{where}: at most 120 characters")

# ---------------------------------------------------------------- categories and rules
cats = {}
for i, c in enumerate(CATEGORIES):
    if c["key"] in cats:
        err(f"category {c['key']}: duplicate key")
    cats[c["key"]] = c
    c["position"] = i + 1
    check_text(f"category {c['key']}", *c["label"])
    types = c["types"].split(",")
    for t in types:
        if t not in AD_TYPES:
            err(f"category {c['key']}: unknown ad type {t}")
    if c["fields"] not in SETS:
        err(f"category {c['key']}: unknown field set {c['fields']}")
    if c["safety"] not in SAFETY_NOTICES:
        err(f"category {c['key']}: unknown safety notice {c['safety']}")
    lo, hi, _ = c["price"]
    if c["price_required"] and (lo is None or hi is None or lo > hi):
        err(f"category {c['key']}: price required but range invalid")
    if c["parent"] is None and ICONS.get(c["key"]) not in ICON_LABELS:
        err(f"category {c['key']}: a top category needs an icon of the icon set (ICONS, src/icons.py)")
for k in ICONS:
    if k not in cats or cats[k]["parent"] is not None:
        err(f"ICONS: {k} is not a top category")

for c in cats.values():
    if c["parent"]:
        p = cats.get(c["parent"])
        if not p:
            err(f"category {c['key']}: parent {c['parent']} missing")
            continue
        if p["parent"]:
            err(f"category {c['key']}: only two levels are expected")
        extra = set(c["types"].split(",")) - set(p["types"].split(","))
        if extra:
            err(f"category {c['key']}: ad types {sorted(extra)} not allowed by parent {p['key']}")
    c["level"] = 2 if c["parent"] else 1

children = defaultdict(list)
for c in cats.values():
    if c["parent"]:
        children[c["parent"]].append(c["key"])
for c in cats.values():
    if c["level"] == 1 and not children[c["key"]] and c["fields"] == "none" and c["launch"] != "later":
        err(f"category {c['key']}: top category with no subcategories needs a field set")
    if c["level"] == 1 and children[c["key"]] and c["fields"] != "none":
        err(f"category {c['key']}: has subcategories, so ads are posted in those; use field set 'none'")

rules = []  # rows of the category_fields table
used_attrs = Counter()
for c in cats.values():
    s = SETS[c["fields"]]
    seen = set()
    cards = 0
    types = set(c["types"].split(","))
    for pos, rule in enumerate(s, 1):
        ak = rule["attr"]
        a = attrs.get(ak)
        where = f"category {c['key']} field {ak}"
        if not a:
            err(f"{where}: unknown attribute")
            continue
        if ak in seen:
            err(f"{where}: listed twice")
        seen.add(ak)
        used_attrs[ak] += 1
        req = [t for t in rule["req"].split(",") if t]
        for t in req:
            if t not in types:
                err(f"{where}: required for '{t}' but the category does not allow that ad type")
        if a.get("private") and (rule["f"] or rule["c"]):
            err(f"{where}: private field cannot be a filter or on the card")
        if a["type"] in ("text", "location") and rule["f"]:
            err(f"{where}: {a['type']} fields cannot be filters")
        cards += bool(rule["c"])
        okeys = {o["key"] for o in options.get(ak, [])}
        for o in rule["opts"] or []:
            if o not in okeys:
                err(f"{where}: option subset value {o} is not an option")
        for uk, vals in (rule["unless"] or {}).items():
            if uk not in {x["attr"] for x in s}:
                err(f"{where}: required_unless refers to {uk}, which is not in this category")
            for v in vals:
                if v not in {o["key"] for o in options.get(uk, [])}:
                    err(f"{where}: required_unless value {uk}={v} is not an option")
        if a["type"] == "dependent_select" and a["depends_on"] not in seen:
            err(f"{where}: must come after {a['depends_on']}")
        for vk in (a.get("visible_when") or {}):
            if vk not in {x["attr"] for x in s}:
                warn(f"{where}: shown only when {vk} has a value, but {vk} is not in this category (field never shows)")
        rules.append(dict(category=c["key"], attribute=ak, position=pos, group=a["group"], required_for=",".join(req),
                          required_unless=rule["unless"], filterable=rule["f"], show_on_card=rule["c"],
                          options_subset=rule["opts"], private=bool(a.get("private"))))
    if cards > 3:
        err(f"category {c['key']}: {cards} fields on the ad card (maximum 3, 07 §2.3)")

for ak in attrs:
    if not used_attrs[ak]:
        warn(f"attribute {ak}: not used by any category")

# ---------------------------------------------------------------- values implied by an option (D29, src/defaults.py)
fields_by_category = defaultdict(dict)  # category -> attribute -> rule
for rule in rules:
    fields_by_category[rule["category"]][rule["attribute"]] = rule


def offered(rule, value):
    """Whether a category's field offers this option (it may offer a subset)."""
    return rule is not None and (rule["options_subset"] is None or value in rule["options_subset"])


implied = {}  # (attribute, option key) -> {implied attribute: option key}
for ak, by_option in IMPLIES.items():
    if ak not in attrs:
        err(f"implies: unknown attribute {ak}")
        continue
    option_keys = {o["key"] for o in options.get(ak, [])}
    for source, values in by_option.items():
        # a model is written (brand key, model name), as in brands.py
        okey = f"{source[0]}_{slug(source[1])}" if isinstance(source, tuple) else source
        where = f"implies {ak}.{okey}"
        if okey not in option_keys:
            err(f"{where}: not an option of {ak}")
            continue
        if not values:
            err(f"{where}: implies nothing")
        for ik, iv in values.items():
            ia = attrs.get(ik)
            if ia is None:
                err(f"{where}: unknown attribute {ik}")
                continue
            if ik == ak or ia["type"] != "select" or ia.get("private") or ia.get("fixed"):
                err(f"{where}: {ik} must be another field, a select, neither private nor fixed")
                continue
            if iv not in {o["key"] for o in options.get(ik, [])}:
                err(f"{where}: {ik}={iv} is not an option")
                continue
            if not any(ak in fields and offered(fields.get(ik), iv) for fields in fields_by_category.values()):
                err(f"{where}: no category has both {ak} and {ik} with {ik}={iv} offered")
        implied[(ak, okey)] = values

# ---------------------------------------------------------------- search synonyms (K-3-04)
def norm(text):
    return re.sub(r"\s+", " ", unicodedata.normalize("NFC", text)).strip()


synonym_rows = []
seen_terms = {}
for scope, term, equivalents in SYNONYMS:
    where = f"synonym '{term}'"
    if scope not in SCOPES:
        err(f"{where}: scope '{scope}' is not one of {', '.join(SCOPES)}")
    clean = norm(term)
    if not clean or len(clean) > 96:
        err(f"{where}: the term must be 1 to 96 characters")
    key = clean.lower()
    if key in seen_terms:
        err(f"{where}: the term is already a group ({seen_terms[key]})")
    seen_terms[key] = scope
    words = []
    for e in equivalents:
        w = norm(e)
        if not w or len(w) > 96:
            err(f"{where}: an equivalent must be 1 to 96 characters")
        elif w.lower() == key or w.lower() in (x.lower() for x in words):
            err(f"{where}: '{w}' is there twice")
        else:
            words.append(w)
    if not words or len(words) > 30:
        err(f"{where}: a group needs 1 to 30 equivalents")
    synonym_rows.append(dict(scope=scope, term=clean, equivalents=words))

# ---------------------------------------------------------------- category icons
ICON_DIR = ROOT / "src" / "icons"
icon_rows = []
for key, (en, si, ta) in ICON_LABELS.items():
    if not re.fullmatch(r"[a-z][A-Za-z]{1,31}", key):
        err(f"icon {key}: a key is a lower-case letter, then up to 31 letters")
    check_text(f"icon {key}", en, si, ta)
    drawing = ICON_DIR / f"{key}.svg"
    if not drawing.exists():
        err(f"icon {key}: no drawing src/icons/{key}.svg")
        continue
    shapes, problems = read_icon(drawing)
    for problem in problems:
        err(f"icon {key} (src/icons/{key}.svg): {problem}")
    icon_rows.append(dict(key=key, label_en=en, label_si=si, label_ta=ta, view_box=VIEW_BOX, shapes=shapes))
for drawing in sorted(ICON_DIR.glob("*.svg")):
    if drawing.stem not in ICON_LABELS:
        err(f"src/icons/{drawing.name}: a drawing without a name in ICON_LABELS")

# ---------------------------------------------------------------- report
for w in warnings:
    print("warning:", w)
for e in errors:
    print("ERROR:", e)
if errors:
    print(f"\n{len(errors)} error(s); nothing written.")
    sys.exit(1)

# ---------------------------------------------------------------- seed files
OUT.mkdir(exist_ok=True)


def j(v):
    return "" if v in (None, {}, []) else json.dumps(v, ensure_ascii=False)


def b(v):
    return "Y" if v else ""


def unit_of(a):
    return ",".join([a["unit"]] if a.get("unit") else a.get("units", []))


cat_rows = []
for c in cats.values():
    lo, hi, src = c["price"]
    cat_rows.append(dict(
        key=c["key"], parent=c["parent"] or "", level=c["level"], position=c["position"],
        name_en=c["label"][0], name_si=c["label"][1], name_ta=c["label"][2], icon=ICONS.get(c["key"], ""),
        launch=c["launch"], status="hidden" if c["launch"] == "later" else "active",
        allowed_ad_types=c["types"], review_mode=c["review"], required_verification=c["verification"],
        price_required=b(c["price_required"]), price_min="" if lo is None else lo, price_max="" if hi is None else hi,
        price_source=src, ad_lifetime_days=c["lifetime"], photo_min=c["photo_min"], photo_max=c["photo_max"],
        safety_notice=c["safety"], note=c.get("note", "")))

attr_rows = []
for a in attrs.values():
    h = a.get("help") or ("", "", "")
    attr_rows.append(dict(
        key=a["key"], label_en=a["label"][0], label_si=a["label"][1], label_ta=a["label"][2],
        type=a["type"], group=a["group"], unit=unit_of(a), min=a.get("min", ""), max=a.get("max", ""),
        depends_on=a.get("depends_on", ""), visible_when=j(a.get("visible_when")), private=b(a.get("private")),
        fixed_column=b(a.get("fixed")), help_en=h[0], help_si=h[1], help_ta=h[2],
        options=len(options.get(a["key"], [])), used_in_categories=used_attrs[a["key"]], note=a.get("note", ""),
        vision_prompt=a.get("vision", "")))

opt_rows = []
for ak, opts in options.items():
    for pos, o in enumerate(opts, 1):
        opt_rows.append(dict(attribute=ak, key=o["key"], parent=o["parent"] or "", position=pos,
                             label_en=o["label"][0], label_si=o["label"][1], label_ta=o["label"][2],
                             translated="Y" if o["translate"] else "", implies=j(implied.get((ak, o["key"])))))

rule_rows = [dict(category=r["category"], attribute=r["attribute"], position=r["position"], group=r["group"],
                  required_for=r["required_for"], required_unless=j(r["required_unless"]), filterable=b(r["filterable"]),
                  show_on_card=b(r["show_on_card"]), options_subset=",".join(r["options_subset"] or []), private=b(r["private"]))
             for r in rules]

unit_rows = [dict(key=u["key"], label_en=u["label"][0], label_si=u["label"][1], label_ta=u["label"][2],
                  dimension=u["dimension"], factor_to_base=u["factor"]) for u in units.values()]


def write_csv(name, rows):
    with open(OUT / name, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
        w.writeheader()
        w.writerows(rows)


write_csv("categories.csv", cat_rows)
write_csv("attributes.csv", attr_rows)
write_csv("options.csv", opt_rows)
write_csv("category_fields.csv", rule_rows)
write_csv("units.csv", unit_rows)

nested = dict(
    version=VERSION, generated=TODAY,
    units=unit_rows,
    attributes=[dict(row, options=[o for o in opt_rows if o["attribute"] == row["key"]]) for row in attr_rows],
    categories=[dict(row, fields=[r for r in rule_rows if r["category"] == row["key"]]) for row in cat_rows],
    safety_notices=SAFETY_NOTICES,
)
(OUT / "catalogue.json").write_text(json.dumps(nested, ensure_ascii=False, indent=1), encoding="utf-8")
(OUT / "icons.json").write_text(json.dumps(dict(version=VERSION, generated=TODAY, icons=icon_rows), ensure_ascii=False, indent=1),
                               encoding="utf-8")
(OUT / "synonyms.json").write_text(json.dumps(dict(version=VERSION, generated=TODAY, synonyms=synonym_rows), ensure_ascii=False, indent=1),
                                  encoding="utf-8")

# ---------------------------------------------------------------- review workbook
TEAL = "0F766E"
HEAD_FONT = Font(name="Arial", bold=True, color="FFFFFF", size=10)
HEAD_FILL = PatternFill("solid", fgColor=TEAL)
INPUT_FILL = PatternFill("solid", fgColor="FFF2CC")
LATER_FILL = PatternFill("solid", fgColor="EEEEEE")
BODY = Font(name="Arial", size=10)
INDIC = Font(name="Nirmala UI", size=11)
BOLD = Font(name="Arial", size=10, bold=True)
THIN = Border(bottom=Side(style="thin", color="DDDDDD"))
WRAP = Alignment(wrap_text=True, vertical="top")

wb = Workbook()
REVIEW_VALUES = '"OK,Change,Unsure"'


def sheet(title, columns, rows, freeze="B2", row_fill=None):
    """columns: list of (header, key or callable, width, kind) where kind is
    'text', 'si', 'ta' (Sinhala / Tamil font), or 'input' (reviewer fills in)."""
    ws = wb.create_sheet(title)
    for ci, (head, _, width, kind) in enumerate(columns, 1):
        cell = ws.cell(row=1, column=ci, value=head)
        cell.font, cell.fill, cell.alignment = HEAD_FONT, HEAD_FILL, Alignment(wrap_text=True, vertical="center")
        ws.column_dimensions[get_column_letter(ci)].width = width
    for ri, row in enumerate(rows, 2):
        fill = row_fill(row) if row_fill else None
        for ci, (_, getter, _, kind) in enumerate(columns, 1):
            value = getter(row) if callable(getter) else (row.get(getter, "") if getter else "")
            cell = ws.cell(row=ri, column=ci, value=value)
            cell.font = INDIC if kind in ("si", "ta") else BODY
            cell.alignment = WRAP
            cell.border = THIN
            if kind == "input":
                cell.fill = INPUT_FILL
            elif fill:
                cell.fill = fill
    ws.row_dimensions[1].height = 32
    ws.freeze_panes = freeze
    ws.auto_filter.ref = f"A1:{get_column_letter(len(columns))}{max(2, len(rows) + 1)}"
    last = len(rows) + 1
    for ci, (head, _, _, kind) in enumerate(columns, 1):
        if kind == "input" and head.endswith("review"):
            dv = DataValidation(type="list", formula1=REVIEW_VALUES, allow_blank=True)
            dv.error = "Choose OK, Change or Unsure"
            ws.add_data_validation(dv)
            col = get_column_letter(ci)
            dv.add(f"{col}2:{col}{max(2, last)}")
    return ws


def lang_review_columns():
    return [
        ("Sinhala review", None, 11, "input"), ("Sinhala correction", None, 26, "input"),
        ("Tamil review", None, 11, "input"), ("Tamil correction", None, 26, "input"),
        ("Comment", None, 30, "input"),
    ]


name_of_cat = {c["key"]: c["label"][0] for c in cats.values()}
label_of_attr = {a["key"]: a["label"][0] for a in attrs.values()}
opt_label = {(o["attribute"], o["key"]): o["label_en"] for o in opt_rows}

# --- Read me
ws = wb.active
ws.title = "Read me"
ws.column_dimensions["A"].width = 24
for col, w in zip("BCDEFGHI", (16, 14, 16, 11, 16, 18, 11, 22)):
    ws.column_dimensions[col].width = w
lines = [
    ("Marketeka — category and attribute catalogue v1 (draft for review)", "title"),
    (f"Version {VERSION}, built {TODAY} by build.py. Backlog item K-0-12.", "body"),
    ("", "body"),
    ("What this is", "head"),
    ("Every category, posting-form field, option and unit the site will start with, in English, Sinhala and Tamil. "
     "The posting form, the search filters and the ad page are generated from these rows (07-category-and-attribute-architecture.md).", "body"),
    ("All Sinhala and Tamil text was written by an AI (Claude) and has not yet been checked by a native speaker. "
     "Brand and model lists were written from general knowledge and have not been checked against ikman, riyasewana or patpat.", "warn"),
    ("", "body"),
    ("Who reviews what", "head"),
    ("Native Sinhala speaker: the Sinhala columns on Categories, Attributes, Options and Units.", "body"),
    ("Native Tamil speaker (Sri Lankan usage): the Tamil columns on the same sheets.", "body"),
    ("Someone who knows the vehicle and phone market: Brands & models (missing or wrong models, and whether what "
     "'Follows from the model' holds for nearly every one on Sri Lankan roads).", "body"),
    ("Owner / product: Open questions, Category fields, and the price ranges and rules on Categories.", "body"),
    ("", "body"),
    ("How to review", "head"),
    ("Only the light-yellow columns are for you. In each 'review' column choose OK, Change or Unsure from the list.", "body"),
    ("If you choose Change, write the text you would use in the 'correction' column. Use 'Comment' for anything else.", "body"),
    ("Write the word an ordinary seller would understand on a phone, not the most formal word. Keep labels short.", "body"),
    ("Do not edit the white columns, add rows or rename sheets: the file is read back automatically. Put additions in a Comment.", "body"),
    ("", "body"),
    ("Example of a reviewed row (from the Options sheet)", "head"),
]
r = 1
for text, kind in lines:
    c = ws.cell(row=r, column=1, value=text)
    c.font = {"title": Font(name="Arial", size=14, bold=True, color=TEAL), "head": Font(name="Arial", size=11, bold=True),
              "warn": Font(name="Arial", size=10, bold=True, color="9C5700"), "body": BODY}[kind]
    if text:
        ws.merge_cells(start_row=r, start_column=1, end_row=r, end_column=9)
        c.alignment = Alignment(wrap_text=True, vertical="top")
        if len(text) > 110:
            ws.row_dimensions[r].height = 30
    r += 1
example_head = ["Attribute", "Option key", "English", "Sinhala", "Sinhala review", "Sinhala correction", "Tamil", "Tamil review", "Comment"]
example_row = ["fuel", "petrol", "Petrol", "පෙට්‍රල්", "OK", "", "பெற்றோல்", "Change", "Example only: Tamil correction would go in its column"]
for ci, v in enumerate(example_head, 1):
    c = ws.cell(row=r, column=ci, value=v)
    c.font, c.fill = HEAD_FONT, HEAD_FILL
for ci, v in enumerate(example_row, 1):
    c = ws.cell(row=r + 1, column=ci, value=v)
    c.font = INDIC if ci in (4, 7) else BODY
    c.alignment = WRAP
    if ci in (5, 6, 8, 9):
        c.fill = INPUT_FILL
r += 3
ws.cell(row=r, column=1, value="Colour key").font = Font(name="Arial", size=11, bold=True)
ws.cell(row=r + 1, column=1, value="Light yellow").fill = INPUT_FILL
ws.cell(row=r + 1, column=2, value="for the reviewer to fill in").font = BODY
ws.cell(row=r + 2, column=1, value="Grey row").fill = LATER_FILL
ws.cell(row=r + 2, column=2, value="category not at launch (later release)").font = BODY
r += 4
ws.cell(row=r, column=1, value="Contents (counts at build time)").font = Font(name="Arial", size=11, bold=True)
counts = [
    ("Categories", f"{len(cat_rows)} ({sum(1 for c in cat_rows if c['launch'] == 'depth')} depth, "
                   f"{sum(1 for c in cat_rows if c['launch'] == 'open')} open, {sum(1 for c in cat_rows if c['launch'] == 'later')} later)"),
    ("Category fields", f"{len(rule_rows)} rows (which field appears in which category, and whether it is required)"),
    ("Attributes", f"{len(attr_rows)} fields"),
    ("Options", f"{sum(1 for o in opt_rows if o['translated'])} translated options"),
    ("Brands & models", f"{sum(1 for o in opt_rows if not o['translated'])} brand and model names (not translated)"),
    ("Units", f"{len(unit_rows)}"),
]
for i, (k, v) in enumerate(counts, 1):
    ws.cell(row=r + i, column=1, value=k).font = BOLD
    ws.cell(row=r + i, column=2, value=v).font = BODY
    ws.merge_cells(start_row=r + i, start_column=2, end_row=r + i, end_column=9)

# --- Open questions
QUESTIONS = [
    ("Scope", "Services opened on 16 Dec 2026 (K-5-18) with ikman's six subcategories; Vehicle services opened with it. The service types "
              "inside each subcategory are a proposal: check the lists, and say whether 'spa / massage' and 'visa' types should exist (left out on purpose)."),
    ("Scope", "Beauty products: only 'New' is offered as a condition. Decide in the posting rules (K-0-14) whether used cosmetics may be sold."),
    ("Design", "A separate brand list per family (vehicle_brand, motorbike_brand, three_wheeler_brand, mobile_brand, computer_brand, tv_brand, "
               "appliance_brand, ac_brand) instead of one brand list. 07 does not say; this keeps each list short."),
    ("Design", "New rule field 'options_subset' (Category fields sheet): a category can offer only some options of a field, "
               "e.g. motorbikes offer Petrol and Electric only. 07 §2.3 does not list it; it is needed by K-1-20."),
    ("Design", "The map pin uses a type 'location', which 07 §4.2 uses but 07 §2.2 does not list. Add the type or drop the field."),
    ("Design", "Condition is a fixed column on every ad (07 §2.5) with four values: New, Used, Reconditioned, Refurbished. "
               "07 §4.1 words the vehicle values differently ('Brand new (unregistered)', 'Registered (used)'); the help text carries that meaning here."),
    ("Scope", "Ad types added beyond 07 §3: 'rent' in Agriculture (farm machinery for hire) and 'wanted' in Education (textbooks wanted). Keep or remove."),
    ("Rules", "For 'wanted' ads only the identifying field (brand, type) is required, never mileage, year or storage (07 §5)."),
    ("Rules", "Floor area is required for sale but optional for rentals; 07 says rentals use 'the sale attributes that apply'."),
    ("Rules", "Ad lifetime: 30 days for property rentals and rooms (07 §6), 60 days for holiday and vehicle rentals. Confirm."),
    ("Rules", "Price ranges marked 'proposal' on the Categories sheet are Claude's guesses; only vehicles, property for sale and mobiles come from 07."),
    ("Rules", "Animals: price may be 0 (free to a good home). Confirm, and confirm with the posting rules which animals are prohibited."),
    ("Additions", "Options added beyond 07: colour Purple; vehicle feature Push start; land types Coconut/tea/rubber and Paddy; property features Well, "
                  "Solar, Gym; property types Penthouse, Room, Boarding; appliance types Rice cooker, Blender, Water heater, Iron, Vacuum; "
                  "'Suitable for' Women only / Men only; rent period Night; rate period Hour and Kilometre; machinery types. Keep or remove."),
    ("Checks", "Compare the Cars, Property and Phones fields with ikman's and riyasewana's posting forms by hand (questions Q3 and Q4 in 18)."),
    ("Checks", "Brand and model lists, especially for 2025–2026 phones and for local brands (Demak, Micro): add what is missing."),
    ("Checks", "Units: confirm perches and acres for land and square feet for floor area are what sellers use (07 §4.2 [A])."),
]
sheet("Open questions",
      [("#", lambda q: q["n"], 5, "text"), ("Topic", "topic", 11, "text"), ("Question", "q", 100, "text"),
       ("Decision", None, 40, "input"), ("Decided by / date", None, 18, "input")],
      [dict(n=i, topic=t, q=q) for i, (t, q) in enumerate(QUESTIONS, 1)], freeze="C2")

# --- Categories
sheet("Categories",
      [("Key", "key", 26, "text"), ("Parent", "parent", 12, "text"), ("English", "name_en", 28, "text"),
       ("Sinhala", "name_si", 28, "si"), ("Tamil", "name_ta", 34, "ta"), *lang_review_columns(),
       ("Launch", "launch", 8, "text"), ("Ad types", "allowed_ad_types", 18, "text"), ("Review mode", "review_mode", 13, "text"),
       ("Price required", "price_required", 8, "text"), ("Price min (Rs.)", "price_min", 13, "text"),
       ("Price max (Rs.)", "price_max", 15, "text"), ("Price range source", "price_source", 10, "text"),
       ("Ad lifetime (days)", "ad_lifetime_days", 9, "text"), ("Photos min", "photo_min", 7, "text"),
       ("Safety notice", "safety_notice", 13, "text"), ("Note", "note", 50, "text")],
      cat_rows, freeze="D2", row_fill=lambda c: LATER_FILL if c["launch"] == "later" else None)

# --- Category fields
def yn(v):
    return "Yes" if v == "Y" else ""


def req_text(row):
    return row["required_for"].replace(",", ", ") if row["required_for"] else "optional"


def cond_text(row):
    parts = []
    if row["required_unless"]:
        for k, vals in json.loads(row["required_unless"]).items():
            parts.append(f"not required when {label_of_attr[k]} = " + " / ".join(opt_label[(k, v)] for v in vals))
    vis = attrs[row["attribute"]].get("visible_when")
    if vis:
        for k, vals in vis.items():
            parts.append(f"shown only when {label_of_attr[k]} = " + " / ".join(opt_label[(k, v)] for v in vals))
    if row["private"]:
        parts.append("private: never shown")
    return "; ".join(parts)


sheet("Category fields",
      [("Category", "category", 24, "text"), ("Category name", lambda x: name_of_cat[x["category"]], 22, "text"),
       ("#", "position", 4, "text"), ("Field", "attribute", 20, "text"), ("Field name", lambda x: label_of_attr[x["attribute"]], 24, "text"),
       ("Required for", req_text, 13, "text"), ("Filter", lambda x: yn(x["filterable"]), 7, "text"),
       ("On card", lambda x: yn(x["show_on_card"]), 7, "text"),
       ("Options offered", lambda x: ", ".join(opt_label[(x["attribute"], k)] for k in x["options_subset"].split(",")) if x["options_subset"] else "all", 26, "text"),
       ("Conditions", cond_text, 34, "text"),
       ("Product review", None, 11, "input"), ("Comment", None, 34, "input")],
      rule_rows, freeze="D2")

# --- Attributes
sheet("Attributes",
      [("Key", "key", 22, "text"), ("English", "label_en", 26, "text"), ("Sinhala", "label_si", 28, "si"), ("Tamil", "label_ta", 30, "ta"),
       *lang_review_columns(),
       ("Help text (English)", "help_en", 40, "text"), ("Help text (Sinhala)", "help_si", 44, "si"), ("Help text (Tamil)", "help_ta", 48, "ta"),
       ("Type", "type", 14, "text"), ("Unit", "unit", 10, "text"), ("Min", "min", 8, "text"), ("Max", "max", 14, "text"),
       ("Depends on", "depends_on", 14, "text"), ("Private", "private", 7, "text"), ("Used in categories", "used_in_categories", 9, "text"),
       ("Note", "note", 40, "text"), ("Read from photos as", "vision_prompt", 28, "text")],
      attr_rows, freeze="C2")

# --- Options (translated)
sheet("Options",
      [("Attribute", "attribute", 20, "text"), ("Field name", lambda x: label_of_attr[x["attribute"]], 20, "text"), ("Option key", "key", 18, "text"),
       ("English", "label_en", 26, "text"), ("Sinhala", "label_si", 30, "si"), ("Tamil", "label_ta", 34, "ta"), *lang_review_columns()],
      [o for o in opt_rows if o["translated"]], freeze="D2")

# --- Brands & models
def implied_text(row):
    """What src/defaults.py says follows from this model (D29), for the market reviewer to check."""
    return "; ".join(f"{label_of_attr[k]}: {opt_label[(k, v)]}" for k, v in json.loads(row["implies"]).items()) if row["implies"] else ""


bm_rows = [o for o in opt_rows if not o["translated"]]
ws_bm = sheet("Brands & models",
              [("List", "attribute", 20, "text"), ("Brand", lambda x: x["parent"] or x["key"], 16, "text"), ("Key", "key", 30, "text"),
               ("Name", "label_en", 26, "text"), ("Follows from the model", implied_text, 40, "text"),
               ("Check", None, 10, "input"), ("Correction or missing models", None, 40, "input"), ("Comment", None, 30, "input")],
              bm_rows, freeze="D2")
dv = DataValidation(type="list", formula1='"OK,Change,Remove,Unsure"', allow_blank=True)
ws_bm.add_data_validation(dv)
dv.add(f"F2:F{len(bm_rows) + 1}")

# --- Units
sheet("Units",
      [("Key", "key", 10, "text"), ("English", "label_en", 12, "text"), ("Sinhala", "label_si", 14, "si"), ("Tamil", "label_ta", 16, "ta"),
       *lang_review_columns(), ("Dimension", "dimension", 14, "text"), ("Factor to base unit", "factor_to_base", 10, "text")],
      unit_rows, freeze="C2")

# --- Search synonyms
sheet("Search synonyms",
      [("Scope", "scope", 12, "text"), ("Term", "term", 22, "text"),
       ("Equivalents (English, romanised)", lambda x: ", ".join(w for w in x["equivalents"] if not SINHALA.search(w) and not TAMIL.search(w)), 40, "text"),
       ("Sinhala", lambda x: ", ".join(w for w in x["equivalents"] if SINHALA.search(w)), 40, "si"),
       ("Tamil", lambda x: ", ".join(w for w in x["equivalents"] if TAMIL.search(w)), 40, "ta"),
       *lang_review_columns()],
      synonym_rows, freeze="C2")

# --- Category icons (names only: the drawings are in src/icons/)
sheet("Icons",
      [("Key", "key", 14, "text"), ("English", "label_en", 24, "text"), ("Sinhala", "label_si", 28, "si"), ("Tamil", "label_ta", 30, "ta"),
       *lang_review_columns()],
      icon_rows, freeze="C2")

wb_path = ROOT / "Marketeka-catalogue-v1-review.xlsx"
wb.save(wb_path)

print(f"ok: {len(cat_rows)} categories, {len(attr_rows)} attributes, {len(opt_rows)} options "
      f"({sum(1 for o in opt_rows if o['translated'])} translated), {len(rule_rows)} category fields, {len(unit_rows)} units, "
      f"{sum(1 for a in attr_rows if a['vision_prompt'])} fields read from photos, {len(implied)} options with implied values, "
      f"{len(synonym_rows)} synonym groups, {len(icon_rows)} icons; "
      f"{len(warnings)} warning(s)")
print(f"wrote {OUT}/*.csv, {OUT}/catalogue.json, {OUT}/synonyms.json, {OUT}/icons.json, {wb_path.name}")
