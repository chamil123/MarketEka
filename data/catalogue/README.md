# Catalogue v1 (backlog K-0-12)

The categories, posting-form fields, options and units Marketeka starts with, in English, Sinhala and Tamil. It is built from the design in `docs/marketplace-research/07-category-and-attribute-architecture.md`.

**Status: draft, not reviewed.** All Sinhala and Tamil text was written by Claude. The brand and model lists come from general knowledge and have not been checked against competitor sites.

## Files

| Path | What it is |
|---|---|
| `src/fields.py` | Units, attributes (form fields) and their option lists; `vision=` marks a field the photo reader may suggest (D29) |
| `src/brands.py` | Brand and model lists (names are not translated) |
| `src/defaults.py` | What follows from a model (every Aqua is a hybrid automatic): suggested with it when the photos suggest the model (D29). Not verified; loaded alone, safely after staff edits, by `catalogue:vision` |
| `src/categories.py` | Category tree, rules per category, which fields each category uses, and the icon each top category starts with (`ICONS`: a key of the icon set) |
| `src/icons.py`, `src/icons/*.svg` | The category icon set: each drawing's name in three languages (the back office's picker) and its drawing, flat shapes in 48x48 (rules at the top of `icons.py`). Built into `out/icons.json`; loaded by `catalogue:import` and, on its own, `catalogue:icons` (safe after staff edits: staff choose icons, never draw them) |
| `src/synonyms.py` | The search synonym dictionary's first lists (K-3-04): words buyers type for the same thing, in any script |
| `build.py` | Checks everything, then writes the files below |
| `out/*.csv`, `out/catalogue.json` | Seed data for the catalogue tables (K-1-19, K-1-20) |
| `out/synonyms.json` | Seed data for `search_synonyms` (K-3-04) |
| `Marketeka-catalogue-v1-review.xlsx` | Workbook for reviewers: Sinhala and Tamil speakers, someone who knows the market, and the owner |

## Build

```bash
python build.py
```

It stops without writing anything if a check fails. The checks cover:

- keys are unique and in `lower_snake_case`;
- parents, attributes, options and units exist;
- a category's ad types fit its parent's;
- required fields only use ad types the category allows;
- at most three fields go on the ad card;
- private fields are never filters;
- each model belongs to its brand;
- Sinhala and Tamil text is NFC-normalised, uses the right script, and uses zero-width joiners only where Sinhala needs them.
- a photo prompt is only on a public single-choice field, in English, with exactly one `{}`, at most 120 characters;
- an implied value names a real model, a select field other than its own, one of that field's options, and a category that has both fields and offers it;
- each synonym group has a known kind, a term that is not another group's, and 1 to 30 equivalents, none twice;
- every top category has an icon of the set, and `ICONS` names top categories only;
- every icon has its names and a drawing, and every drawing has a name; a drawing holds only path, circle, ellipse, rect, line and polygon, with geometry, hex colours and opacity (no groups, text, links, styles, scripts, gradients or images).

## Review flow

1. Send the workbook to the reviewers. The *Read me* sheet tells each reviewer which columns are theirs.
2. When it comes back, apply each "Change" to `src/` and record decisions from *Open questions* in `docs/marketplace-research/18-open-questions-and-decisions.md`.
3. Rebuild, bump `VERSION` in `build.py`, and send out only the rows that changed.

The workbook is generated output: edit `src/`, not the workbook, then rebuild.
