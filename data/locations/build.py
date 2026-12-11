"""Builds the location seed (backlog K-0-13) from the madurapa dataset plus
src/curated.py, audits it, and writes seed files and a review workbook.

  out/locations.csv       provinces, districts and cities in one table (11-database-design.md, `locations`)
  out/locations.json      the same, nested
  out/changes.csv         every row the build changed, moved or excluded, with the reason
  Marketeka-locations-v1-review.xlsx

Usage: python -I -X utf8 build.py
The source dump is read as data only (no SQL is executed).
"""
import csv
import json
import math
import re
import statistics
import sys
import unicodedata
from collections import Counter, defaultdict
from datetime import date
from pathlib import Path

ROOT = Path(__file__).parent
sys.path.insert(0, str(ROOT / "lib"))
sys.path.insert(0, str(ROOT / "src"))
from curated import (ALIASES, COORDINATE_OVERRIDES, DELIVERY_POINT_EXCEPTIONS,  # noqa: E402
                     DELIVERY_POINT_WORDS, LAUNCH_DISTRICTS, TAMIL_ALIAS_PROVINCES)
from romanise import fold, readable  # noqa: E402
from sqldump import read_inserts  # noqa: E402

VERSION = "1.0-draft"
SOURCE = next((ROOT / "source").glob("madurapa-*"))
COMMIT = (SOURCE / "COMMIT").read_text().strip()
OUT = ROOT / "out"
SL_BOX = (5.85, 9.9, 79.5, 81.95)  # lat min, lat max, lng min, lng max

provinces = read_inserts(SOURCE / "provinces.sql", "provinces")
districts = read_inserts(SOURCE / "districts.sql", "districts")
cities = read_inserts(SOURCE / "cities.sql", "cities")

errors = []
changes = []  # dict(source_id, level, name, action, detail)


def change(row, action, detail):
    changes.append(dict(source_id=row.get("id", ""), district=row.get("_district", ""), name=row["name_en"], action=action, detail=detail))


def slugify(s):
    s = unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", s.lower()).strip("-")


def hav(a, b):
    p = math.radians
    x = math.sin(p(b[0] - a[0]) / 2) ** 2 + math.cos(p(a[0])) * math.cos(p(b[0])) * math.sin(p(b[1] - a[1]) / 2) ** 2
    return 2 * 6371 * math.asin(math.sqrt(x))


# ---------------------------------------------------------------- text clean-up
SINHALA = re.compile(r"[඀-෿]")
TAMIL = re.compile(r"[஀-௿]")


def clean_text(row, field):
    v = row[field]
    if v is None:
        return
    orig = v
    v = v.replace("&amp;", "&").replace("&nbsp;", " ")
    v = unicodedata.normalize("NFC", v)
    v = " ".join(v.split())
    if field == "name_si" and re.search("(?<!ර)්[යර]", v):
        # ්ය / ්ර without a joiner may be a missing yansaya / rakaransaya, or a compound written with
        # hal-kirima (පස් + යාල). Not changed automatically: a native speaker decides.
        row.setdefault("_text_flags", []).append("Sinhala ්ය / ්ර without joiner: yansaya / rakaransaya, or two separate letters?")
    if v != orig:
        change(row, "text fixed", f"{field}: {orig!r} -> {v!r}")
        row[field] = v


for row in provinces + districts + cities:
    for f in ("name_en", "name_si", "name_ta", "sub_name_en", "sub_name_si", "sub_name_ta"):
        if f in row:
            clean_text(row, f)

prov = {p["id"]: p for p in provinces}
dist = {d["id"]: d for d in districts}
for c in cities:
    c["_district"] = dist[c["district_id"]]["name_en"]
    c["lat"] = float(c["latitude"]) if c["latitude"] else None
    c["lng"] = float(c["longitude"]) if c["longitude"] else None
    c["flags"] = list(c.get("_text_flags", []))
    c["status"] = "active"
    c["aliases"] = []

if len(provinces) != 9 or len(districts) != 25:
    errors.append(f"expected 9 provinces and 25 districts, got {len(provinces)} and {len(districts)}")

# ---------------------------------------------------------------- delivery points
dp = re.compile(r"\b(" + "|".join(re.escape(w) for w in DELIVERY_POINT_WORDS) + r")\b", re.I)
for c in cities:
    if c["name_en"] in DELIVERY_POINT_EXCEPTIONS:
        continue
    if dp.search(c["name_en"]):
        c["status"] = "excluded"
        change(c, "excluded", "postal delivery point (building, street or institution), not a place")

active = lambda: [c for c in cities if c["status"] == "active"]  # noqa: E731

# ---------------------------------------------------------------- "<X> Town" duplicates and same-name duplicates
by_name = defaultdict(list)
for c in active():
    by_name[(c["district_id"], c["name_en"].lower())].append(c)
for c in active():
    m = re.fullmatch(r"(.+) Town", c["name_en"])
    if m and (c["district_id"], m.group(1).lower()) in by_name:
        keep = by_name[(c["district_id"], m.group(1).lower())][0]
        c["status"] = "merged"
        keep["aliases"].append(c["name_en"])
        change(c, "merged", f"same place as {keep['name_en']} (id {keep['id']}); kept as an alias")

by_name = defaultdict(list)
for c in active():
    by_name[(c["district_id"], c["name_en"].lower())].append(c)
for (_, _), group in by_name.items():
    if len(group) < 2:
        continue
    keep = group[0]
    for other in group[1:]:
        near = keep["lat"] and other["lat"] and hav((keep["lat"], keep["lng"]), (other["lat"], other["lng"])) < 5
        if near:
            other["status"] = "merged"
            for f in ("name_si", "name_ta"):
                if other[f] != keep[f]:
                    keep.setdefault("_alt_" + f, []).append(other[f])
            change(other, "merged", f"duplicate of id {keep['id']} within 5 km; other spellings kept for review")
            keep["flags"].append(f"duplicate merged (id {other['id']}): check which spelling is right")
        else:
            for x in group:
                x["flags"].append("same name twice in this district, more than 5 km apart: two places or one mistake?")

# ---------------------------------------------------------------- coordinates and district checks
for c in active():
    o = COORDINATE_OVERRIDES.get(c["name_en"])
    if o:
        change(c, "coordinates corrected", f"({c['lat']}, {c['lng']}) -> ({o[0]}, {o[1]}): {o[2]}")
        c["lat"], c["lng"] = o[0], o[1]
        c["flags"].append("coordinates corrected by hand")

centre, p90 = {}, {}
for did in dist:
    pts = [(c["lat"], c["lng"]) for c in active() if c["district_id"] == did and c["lat"]]
    centre[did] = (statistics.median(p[0] for p in pts), statistics.median(p[1] for p in pts))
    ds = sorted(hav(centre[did], p) for p in pts)
    p90[did] = ds[int(0.9 * (len(ds) - 1))]

prefix_votes = defaultdict(Counter)  # postcode prefix -> district votes
for c in active():
    if c["postcode"]:
        prefix_votes[c["postcode"][:2]][c["district_id"]] += 1
own_prefix_share = defaultdict(Counter)
for c in active():
    if c["postcode"]:
        own_prefix_share[c["district_id"]][c["postcode"][:2]] += 1

for c in active():
    did = c["district_id"]
    if c["lat"] is None:
        c["flags"].append("no coordinates")
        continue
    if not (SL_BOX[0] <= c["lat"] <= SL_BOX[1] and SL_BOX[2] <= c["lng"] <= SL_BOX[3]):
        change(c, "coordinates removed", f"({c['lat']}, {c['lng']}) is outside Sri Lanka")
        c["lat"] = c["lng"] = None
        c["flags"].append("coordinates removed: outside Sri Lanka")
        continue
    dist_own = hav(centre[did], (c["lat"], c["lng"]))
    far = dist_own > max(25, 2 * p90[did])
    nearest = min(dist, key=lambda k: hav(centre[k], (c["lat"], c["lng"])))
    pc_district = None
    if c["postcode"]:
        votes = prefix_votes[c["postcode"][:2]]
        top, n = votes.most_common(1)[0]
        share_here = own_prefix_share[did][c["postcode"][:2]] / sum(own_prefix_share[did].values())
        if top != did and share_here < 0.05 and n >= 5:
            pc_district = top
    if far and pc_district and pc_district == nearest:
        new = dist[pc_district]["name_en"]
        change(c, "moved district", f"{c['_district']} -> {new}: postcode {c['postcode']} and coordinates "
                                    f"({round(dist_own)} km from {c['_district']}'s centre) both point to {new}")
        c["flags"].append(f"moved from {c['_district']}: postcode and coordinates both point to {new}")
        c["district_id"], c["_district"] = pc_district, new
    elif far:
        change(c, "coordinates removed", f"({c['lat']}, {c['lng']}) is {round(dist_own)} km from {c['_district']}'s centre")
        c["flags"].append(f"coordinates removed: {round(dist_own)} km from the district centre"
                          + (f"; postcode suggests {dist[pc_district]['name_en']}" if pc_district else ""))
        c["lat"] = c["lng"] = None
    elif pc_district:
        c["flags"].append(f"check district: postcode {c['postcode']} is usually {dist[pc_district]['name_en']}")

shared = Counter((c["lat"], c["lng"]) for c in active() if c["lat"])
for c in active():
    if c["lat"] and shared[(c["lat"], c["lng"])] > 1:
        c["flags"].append(f"coordinates shared with {shared[(c['lat'], c['lng'])] - 1} other place(s): approximate")

for c in active():
    if c["name_si"] and TAMIL.search(c["name_si"]) or c["name_ta"] and SINHALA.search(c["name_ta"]):
        errors.append(f"{c['name_en']}: wrong script")
    if re.search(r"[A-Za-z]", c["name_si"] or "") or re.search(r"[A-Za-z]", c["name_ta"] or ""):
        c["flags"].append("Latin letters inside the Sinhala or Tamil name")
    if re.search(r"\(.*\)", c["name_en"]):
        c["flags"].append("name has a bracketed qualifier: keep, or move it to an alias?")

# ---------------------------------------------------------------- Colombo areas: sub_name becomes an alias
for c in active():
    if c["sub_name_en"]:
        c["aliases"].append(c["sub_name_en"])

# ---------------------------------------------------------------- curated aliases
city_by_en = defaultdict(list)
for c in active():
    city_by_en[c["name_en"]].append(c)
dist_by_en = {d["name_en"]: d for d in districts}
for d in districts:
    d["aliases"] = []
for key, names in ALIASES.items():
    if key.startswith("district:"):
        target = [dist_by_en[key.split(":", 1)[1]]]
    else:
        target = city_by_en.get(key, [])
    if not target:
        errors.append(f"curated alias target not found: {key}")
    for t in target:
        t["aliases"].extend(n for n in names if n not in t["aliases"])

# ---------------------------------------------------------------- romanised aliases
for c in active():
    p = prov[dist[c["district_id"]]["province_id"]]["name_en"]
    c["romanised_si"] = readable(c["name_si"]) if c["name_si"] else ""
    c["romanised_ta"] = readable(c["name_ta"]) if c["name_ta"] and p in TAMIL_ALIAS_PROVINCES else ""
for d in districts:
    p = prov[d["province_id"]]["name_en"]
    d["romanised_si"] = readable(d["name_si"])
    d["romanised_ta"] = readable(d["name_ta"]) if p in TAMIL_ALIAS_PROVINCES else ""

# an alias must not be another place's name, or search would mix the two up
place_folds = defaultdict(set)
for c in active():
    place_folds[fold(c["name_en"])].add(("city", c["id"], f"{c['name_en']}, {c['_district']}"))
for d in districts:
    place_folds[fold(d["name_en"])].add(("district", d["id"], f"{d['name_en']} district"))

# possible duplicates that differ only in English spelling: same Sinhala name within 5 km
by_si = defaultdict(list)
for c in active():
    by_si[(c["district_id"], c["name_si"])].append(c)
for group in by_si.values():
    for i, a in enumerate(group):
        for b_ in group[i + 1:]:
            if a["lat"] and b_["lat"] and hav((a["lat"], a["lng"]), (b_["lat"], b_["lng"])) < 5:
                a["flags"].append(f"possible duplicate of {b_['name_en']} (id {b_['id']}): same Sinhala name, under 5 km apart")
                b_["flags"].append(f"possible duplicate of {a['name_en']} (id {a['id']}): same Sinhala name, under 5 km apart")


def final_aliases(obj, kind):
    me = (kind, obj["id"])
    own = fold(obj["name_en"])
    curated = [(a, "curated") for a in obj["aliases"]]
    generated = [(obj.get("romanised_si", ""), "Sinhala"), (obj.get("romanised_ta", ""), "Tamil")]
    out = []
    for a, origin in curated + generated:
        f = fold(a) if a else ""
        if not f or f == own or f in (fold(x) for x in out):
            continue
        clash = {x for x in place_folds.get(f, set()) if x[:2] != me}
        if kind == "city":
            clash = {x for x in clash if x[:2] != ("district", obj["district_id"])}  # a town named like its district is normal
        if clash:
            # Not added either way: search would mix the two places up.
            # A curated name that is also a separate place (Pettah area vs Colombo 11) needs no flag.
            if origin != "curated":
                other = sorted(x[2] for x in clash)[0]
                obj.setdefault("flags", []).append(
                    f"the {origin} name, romanised, matches another place ({other}): wrong name in the source, or a spelling coincidence?")
            continue
        out.append(a)
    return out


# ---------------------------------------------------------------- slugs
slugs = {}
for p in provinces:
    p["slug"] = slugify(p["name_en"]) + "-province"
for d in districts:
    d["slug"] = slugify(d["name_en"])
    slugs[d["slug"]] = ("district", d["id"])
name_count = Counter(slugify(c["name_en"]) for c in active())
for c in sorted(active(), key=lambda c: int(c["id"])):
    s = slugify(c["name_en"])
    if s in slugs or name_count[s] > 1:
        s2 = f"{s}-{slugify(c['_district'])}"
        if s == slugify(c["_district"]):
            s2 = f"{s}-city"
        s = s2
    if s in slugs:
        errors.append(f"slug clash: {s}")
    slugs[s] = ("city", c["id"])
    c["slug"] = s

for e in errors:
    print("ERROR:", e)
if errors:
    sys.exit(1)

# ---------------------------------------------------------------- seed table
OUT.mkdir(exist_ok=True)
rows = []
for p in provinces:
    rows.append(dict(key=p["slug"], parent="", level="province", name_en=p["name_en"], name_si=p["name_si"], name_ta=p["name_ta"],
                     aliases="[]", lat="", lng="", postcode="", status="active", source_id=f"province:{p['id']}", flags=""))
for d in districts:
    d["final_aliases"] = final_aliases(d, "district")
    rows.append(dict(key=d["slug"], parent=prov[d["province_id"]]["slug"], level="district", name_en=d["name_en"], name_si=d["name_si"],
                     name_ta=d["name_ta"], aliases=json.dumps(d["final_aliases"], ensure_ascii=False),
                     lat=round(centre[d["id"]][0], 5), lng=round(centre[d["id"]][1], 5), postcode="", status="active",
                     source_id=f"district:{d['id']}", flags="; ".join(d.get("flags", []))))
launch_ids = {d["id"] for d in districts if d["name_en"] in LAUNCH_DISTRICTS}
for c in sorted(active(), key=lambda c: (c["_district"], c["name_en"])):
    c["final_aliases"] = final_aliases(c, "city")
    rows.append(dict(key=c["slug"], parent=dist[c["district_id"]]["slug"], level="city", name_en=c["name_en"], name_si=c["name_si"],
                     name_ta=c["name_ta"], aliases=json.dumps(c["final_aliases"], ensure_ascii=False),
                     lat="" if c["lat"] is None else c["lat"], lng="" if c["lng"] is None else c["lng"], postcode=c["postcode"] or "",
                     status="active", source_id=f"city:{c['id']}", flags="; ".join(c["flags"])))

with open(OUT / "locations.csv", "w", newline="", encoding="utf-8") as f:
    w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
    w.writeheader()
    w.writerows(rows)
with open(OUT / "changes.csv", "w", newline="", encoding="utf-8") as f:
    w = csv.DictWriter(f, fieldnames=list(changes[0].keys()))
    w.writeheader()
    w.writerows(changes)
(OUT / "locations.json").write_text(json.dumps(dict(
    version=VERSION, generated=date.today().isoformat(),
    source=dict(repo="github.com/madurapa/sri-lanka-provinces-districts-cities", commit=COMMIT, licence="MIT"),
    locations=[dict(r, aliases=json.loads(r["aliases"])) for r in rows]), ensure_ascii=False, indent=1), encoding="utf-8")

# ---------------------------------------------------------------- summary
act = Counter(ch["action"] for ch in changes)
n_city = sum(1 for r in rows if r["level"] == "city")
flagged = [c for c in active() if c["flags"]]
summary = dict(
    source_cities=len(cities), seed_cities=n_city, launch_district_cities=sum(1 for c in active() if c["district_id"] in launch_ids),
    excluded=act["excluded"], merged=act["merged"], moved=act["moved district"], coords_removed=act["coordinates removed"],
    coords_corrected=act["coordinates corrected"], text_fixed=act["text fixed"], flagged=len(flagged),
    with_aliases=sum(1 for c in active() if c["final_aliases"]), no_postcode=sum(1 for c in active() if not c["postcode"]))
print(json.dumps(summary, indent=1))

# ---------------------------------------------------------------- review workbook
from openpyxl import Workbook  # noqa: E402
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side  # noqa: E402
from openpyxl.utils import get_column_letter  # noqa: E402
from openpyxl.worksheet.datavalidation import DataValidation  # noqa: E402

TEAL = "0F766E"
HEAD_FONT = Font(name="Arial", bold=True, color="FFFFFF", size=10)
HEAD_FILL = PatternFill("solid", fgColor=TEAL)
INPUT_FILL = PatternFill("solid", fgColor="FFF2CC")
FLAG_FILL = PatternFill("solid", fgColor="FDE2E1")
BODY = Font(name="Arial", size=10)
INDIC = Font(name="Nirmala UI", size=11)
WRAP = Alignment(wrap_text=True, vertical="top")
THIN = Border(bottom=Side(style="thin", color="DDDDDD"))
wb = Workbook()


def sheet(title, columns, data, freeze="C2", lists=None):
    ws = wb.create_sheet(title)
    for ci, (head, _, width, kind) in enumerate(columns, 1):
        cell = ws.cell(row=1, column=ci, value=head)
        cell.font, cell.fill, cell.alignment = HEAD_FONT, HEAD_FILL, Alignment(wrap_text=True, vertical="center")
        ws.column_dimensions[get_column_letter(ci)].width = width
    for ri, item in enumerate(data, 2):
        for ci, (_, getter, _, kind) in enumerate(columns, 1):
            v = getter(item) if callable(getter) else (item.get(getter, "") if getter else "")
            cell = ws.cell(row=ri, column=ci, value=v)
            cell.font = INDIC if kind in ("si", "ta") else BODY
            cell.alignment, cell.border = WRAP, THIN
            if kind == "input":
                cell.fill = INPUT_FILL
            elif kind == "flags" and v:
                cell.fill = FLAG_FILL
    ws.row_dimensions[1].height = 32
    ws.freeze_panes = freeze
    ws.auto_filter.ref = f"A1:{get_column_letter(len(columns))}{max(2, len(data) + 1)}"
    for ci, (head, _, _, kind) in enumerate(columns, 1):
        values = (lists or {}).get(head) or ('"OK,Change,Unsure"' if kind == "input" and head.endswith("review") else None)
        if values:
            dv = DataValidation(type="list", formula1=values, allow_blank=True)
            ws.add_data_validation(dv)
            col = get_column_letter(ci)
            dv.add(f"{col}2:{col}{max(2, len(data) + 1)}")
    return ws


REVIEW = [("Sinhala review", None, 10, "input"), ("Sinhala correction", None, 22, "input"),
          ("Tamil review", None, 10, "input"), ("Tamil correction", None, 22, "input"),
          ("Other names to add", None, 22, "input"), ("Comment", None, 26, "input")]

ws = wb.active
ws.title = "Read me"
ws.column_dimensions["A"].width = 110
text = [
    ("Marketeka — location list v1 (draft for review)", Font(name="Arial", size=14, bold=True, color=TEAL)),
    (f"Version {VERSION}, built {date.today().isoformat()}. Backlog item K-0-13, question Q35.", BODY),
    (f"Source: github.com/madurapa/sri-lanka-provinces-districts-cities, commit {COMMIT[:7]} (MIT licence), cleaned by build.py.", BODY),
    ("", BODY),
    ("What is in it", Font(name="Arial", size=11, bold=True)),
    (f"9 provinces, 25 districts and {n_city} towns and areas, with names in English, Sinhala and Tamil, other names people use, "
     "postcode and approximate coordinates. Sellers pick a district and then a town (06 §3).", BODY),
    ("The Sinhala and Tamil names come from the source dataset, which has never been checked. The added 'other names' were written by "
     "an AI (Claude). Neither has been reviewed by a native speaker.", Font(name="Arial", size=10, bold=True, color="9C5700")),
    ("", BODY),
    ("What to review first", Font(name="Arial", size=11, bold=True)),
    (f"1. 'Needs a decision': {len(changes)} automatic changes and {len(flagged)} flagged places. Accept or reject each.", BODY),
    (f"2. 'Launch districts': the {summary['launch_district_cities']} places in Colombo, Gampaha and Kandy, where the site starts. "
     "Native Sinhala and Tamil speakers check every name here.", BODY),
    ("3. 'Districts': the 25 district names and their other names.", BODY),
    ("4. 'Other districts': lower priority; review before each district opens.", BODY),
    ("", BODY),
    ("How to review", Font(name="Arial", size=11, bold=True)),
    ("Only the light-yellow columns are for you. Choose OK, Change or Unsure in each 'review' column; if Change, write your spelling "
     "in the 'correction' column. In 'Other names to add', list names people type for the place (for example Kotte for Sri Jayawardenepura).", BODY),
    ("Pink cells show what the build found suspicious. Do not edit white columns, add rows or rename sheets: the file is read back automatically.", BODY),
    ("", BODY),
    ("Example of a reviewed row", Font(name="Arial", size=11, bold=True)),
    ("Kadawatha | කඩවත | கடவதை | Sinhala review: OK | Tamil review: Change | Tamil correction: கடவத்தை | Other names to add: (blank) | "
     "Comment: Example only — shows how a correction is written.", BODY),
]
for i, (t, font) in enumerate(text, 1):
    c = ws.cell(row=i, column=1, value=t)
    c.font, c.alignment = font, Alignment(wrap_text=True, vertical="top")

QUESTIONS = [
    "Slugs: a district keeps the plain name (kandy); a town with the same name as its district becomes '<name>-city' (kandy-city); "
    "a town name used in several districts gets the district added (e.g. madipola-matale). Agree, or prefer another rule?",
    "Postal delivery points (museum, parliament, streets, army camp) are excluded. They are postcodes, not places a seller would pick. Agree?",
    "Rows are moved to another district only when the postcode and the coordinates both point there. Check each move on 'Needs a decision'.",
    "Coordinates far from their district are removed rather than guessed. Those places then cannot be found by distance (radius search, R2) until fixed.",
    "Romanised Tamil names are added as other names only in the Northern and Eastern provinces; elsewhere the Tamil rendering of a "
    "Sinhala name romanises badly (கண்டி -> 'kanti'). Agree?",
    "Neighbourhoods inside Colombo (Kirulapana, Narahenpita, Nawala…) stay separate places, and the numbered areas (Colombo 1–15) carry the "
    "old area names as other names. People search both ways (06 §3).",
    "Postcodes are kept but not used for search (06 §3). The dataset lacks a postcode for some places.",
]
sheet("Open questions", [("#", lambda q: q[0], 5, "text"), ("Question", lambda q: q[1], 110, "text"),
                         ("Decision", None, 40, "input")], list(enumerate(QUESTIONS, 1)), freeze="B2")

sheet("Needs a decision",
      [("Source id", "source_id", 9, "text"), ("District", "district", 14, "text"), ("Place", "name", 26, "text"),
       ("What the build did", "action", 18, "text"), ("Why", "detail", 70, "flags"), ("Decision", None, 12, "input"),
       ("Comment", None, 30, "input")],
      [ch for ch in changes if ch["action"] != "text fixed"]
      + [dict(source_id=c["id"], district=c["_district"], name=c["name_en"], action="flagged", detail="; ".join(c["flags"]))
         for c in sorted(flagged, key=lambda c: (c["_district"], c["name_en"]))
         if not any(ch["source_id"] == c["id"] and ch["action"] != "text fixed" for ch in changes)]
      + [ch for ch in changes if ch["action"] == "text fixed"],
      freeze="D2", lists={"Decision": '"Accept,Reject,Unsure"'})

sheet("Districts",
      [("Key", "slug", 14, "text"), ("Province", lambda d: prov[d["province_id"]]["name_en"], 14, "text"),
       ("English", "name_en", 16, "text"), ("Sinhala", "name_si", 18, "si"), ("Tamil", "name_ta", 20, "ta"),
       ("Other names", lambda d: ", ".join(d["final_aliases"]), 36, "text"), *REVIEW], districts)

city_cols = [("Key", "slug", 22, "text"), ("District", "_district", 12, "text"), ("English", "name_en", 22, "text"),
             ("Sinhala", "name_si", 22, "si"), ("Tamil", "name_ta", 24, "ta"),
             ("Other names", lambda c: ", ".join(c["final_aliases"]), 30, "text"),
             ("Postcode", lambda c: c["postcode"] or "", 8, "text"), ("Flags", lambda c: "; ".join(c["flags"]), 40, "flags"), *REVIEW]
ordered = sorted(active(), key=lambda c: (c["_district"], c["name_en"]))
sheet("Launch districts", city_cols, [c for c in ordered if c["district_id"] in launch_ids])
sheet("Other districts", city_cols, [c for c in ordered if c["district_id"] not in launch_ids])

path = ROOT / "Marketeka-locations-v1-review.xlsx"
wb.save(path)
print(f"wrote {OUT}/locations.csv, changes.csv, locations.json, {path.name}")
