# Location seed v1 (backlog K-0-13, question Q35)

Provinces, districts and towns for the location picker and location search, in English, Sinhala and Tamil. Each place also has other names people use, a postcode and approximate coordinates. The structure follows `docs/marketplace-research/06-sri-lanka-market-requirements.md` §3 and the `locations` table in `11-database-design.md`.

**Status: draft, not reviewed by native speakers.**

## Source

`github.com/madurapa/sri-lanka-provinces-districts-cities`, MIT licence. It is pinned at the commit in `source/madurapa-*/COMMIT` (last change 4 Jul 2026). The dump is read as data only; no SQL is run.

## What `build.py` does to the source

| Step | Rule |
|---|---|
| Text | NFC; `&amp;` decoded. A Sinhala name with ්ය / ්ර and no zero-width joiner is flagged, not changed: it may be a missing yansaya / rakaransaya or a compound written with hal-kirima (පස්යාල) |
| Delivery points | Rows that are buildings, streets or institutions (Parliament, museums, army camps, streets) are excluded. Exceptions are real villages: Central Camp, Madhu Road |
| Duplicates | "<X> Town" merged into X. The same name twice in one district within 5 km is merged. Same Sinhala name within 5 km is flagged only |
| Wrong district | A row moves only when its postcode **and** its coordinates both point to the same other district. Postcode alone is only flagged |
| Bad coordinates | Points outside Sri Lanka, or far from their district, are removed rather than guessed. Colombo 1 is corrected by hand (`src/curated.py`) |
| Other names | Colombo 1–15 get their area names (Fort, Kollupitiya, Wellawatte…). A few places get their second names (Galkissa, Kotte, Meegamuwa). The Sinhala name is romanised for every place, and the Tamil name in the Northern and Eastern provinces. A name that would match another place is not added |
| Slugs | District: plain name (`kandy`). A town with its district's name: `kandy-city`. A town name used in several districts gets the district added |

Every change is listed in `out/changes.csv` and on the workbook's *Needs a decision* sheet.

## Files

| Path | What it is |
|---|---|
| `build.py` | Audit and build; stops if a check fails |
| `src/curated.py` | Hand-written additions: aliases, coordinate fixes, delivery-point words, launch districts |
| `lib/` | Dump reader; romaniser (Python port of `spikes/search/lib/normalize.mjs`) |
| `out/locations.csv`, `out/locations.json` | Seed for K-1-19 |
| `out/changes.csv` | What the build changed, and why |
| `Marketeka-locations-v1-review.xlsx` | Review workbook; *Read me* says who reviews what |

## Build

```bash
python -X utf8 build.py
```

Edit `src/`, never the outputs. After review, apply corrections to `src/curated.py`, or add an override table there, then rebuild.
