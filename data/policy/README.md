# Policy pack v1 (backlog K-0-14)

The posting rules with rule codes, the prohibited and gated items, safety notices, chat warnings, and strikes and appeals, in English, Sinhala and Tamil.

**Status: draft.** All Sinhala and Tamil text was written by Claude and has not been reviewed by native speakers. The legal basis is taken from the blueprint's summaries (`06` §9, research notes D §3.6). No lawyer has reviewed it (owner's decision D6, question Q27).

## Files

| Path | What it is |
|---|---|
| `src/rules.py` | 41 rule codes; sanctions; appeals; rules-page introduction |
| `src/notices.py` | 8 safety notices (the 7 keys the catalogue uses, plus `delivery`), each with a title for its page in the safety centre (K-4-10), screening terms, and 5 chat warnings: who sees each and what sets it off |
| `src/chat_terms.csv`, `src/chat_phrases.csv` | The chat warnings' trigger words (123, in English, romanised, Sinhala and Tamil) and the precision test's phrases (66), each phrase marked `claude` (a draft) or `native` (written, corrected or confirmed by a native speaker). CSV, so that `read_review.py` can write reviewers' changes back (`src/chat_lists.py` reads them) |
| `src/pages.py` | The help pages and the about page (K-4-21): a title, a one-line summary and a body of blocks (paragraphs, "## " headings, "- " lists) in three languages |
| `src/replies.py` | Canned replies for moderators (K-L-04): ready notes to the seller, each with its rule (or any rule), in three languages |
| `MODERATION.md` | Procedure for moderators (English, staff-facing) |
| `build.py` | Checks, then writes the files below; stops if a check fails |
| `read_review.py` | Reads native speakers' work on the chat warnings back from a returned workbook (K-4-06): see below |
| `out/rule_codes.csv`, `out/safety_notices.csv`, `out/chat_warnings.csv`, `out/chat_triggers.csv`, `out/screening_terms.csv`, `out/pages.csv`, `out/canned_replies.csv`, `out/policy.json` | Seed data for `rule_codes`, `safety_notices`, `pages` and `canned_replies` (11 §4), for the chat warnings (MSG-04, K-4-05) and for the risk rules (K-2-17, K-2-18). `php artisan catalogue:import` loads the safety notices, the rule codes, the screening terms, the chat warnings and the pages (`policy.json`). Once staff have edited any of them in the back office (K-4-21), the database is the source and the import refuses to run without `--force`. The API's precision test reads `chat_test_phrases` from `policy.json` |
| `Marketeka-policy-v1-review.xlsx` | Review workbook; *Read me* says who reviews what |

## Rule code groups

| Letter | Group | Typical decision |
|---|---|---|
| P | Prohibited items | Remove |
| G | Categories with extra checks (animals, medical equipment) | Return |
| C | Ad content (category, title, details, photos, price, contact details, language, place, seller type) | Return |
| D | Duplicates and spam | Remove |
| F | Scams and fraud | Remove, or account action |
| A | Accounts and behaviour | Account action |
| L | Legal requests | Remove |

## What the build checks

- Codes are unique and well formed.
- Each code has a decision, severity, basis, and a fix hint where the ad can be fixed.
- Every text exists in all three languages, in the right script and NFC-normalised. Zero-width joiners are used where Sinhala needs them.
- Categories named by a rule exist in `../catalogue`.
- Every safety-notice key the catalogue uses has a text.
- Rules found by keyword have screening terms, and every list states the ordinary uses it would catch by mistake.
- No screening term matches a brand, model or option name in the catalogue.
- `MODERATION.md` names only real codes.
- Each chat warning says who sees it (`both`, `buyer`, `seller` or `recipient`, the one who received the message) and how it is found (`first`: the top of every conversation; `link`; `terms`). A `terms` warning has trigger words in all four spellings (English, romanised, Sinhala, Tamil), each in its own script, and says what ordinary words they may catch by mistake.
- Every `terms` warning has test phrases that must set it off, in all four spellings, and there are harmless phrases in each that must set off nothing. Each phrase is in its language's script, once, and says who wrote it. The build warns, without stopping, while any phrase is still Claude's draft.
- Every page (K-4-21) has a key fit for its address, a group (`help` or `about`), and its title, summary and blocks in all three languages; each block is the same kind (paragraph, heading or list, with as many lines) in each language, and none carries a web address. The about page exists.

```bash
python -X utf8 build.py
```

Screening terms only **hold** an ad for a person to review. They never reject one. Chat trigger words only add a warning under the message: the message is still delivered as written.

Trigger words are matched as `App\Shared\I18n\Terms` does it, in the API: English and romanised words whole, with their plural or romanised endings (`aththikaram` finds `aththikaramak`); Sinhala and Tamil words from the start of a word, so write a stem without its final virama or pulli (`முற்பண` finds `முற்பணம்`).

## The chat warnings' precision test with native speakers (K-4-06)

The test is only as good as its phrases, so native speakers write them. They work in the review workbook:

- **Chat test phrases:** whether each phrase sounds like a real message (OK, Change with a better phrase, Remove, Unsure);
- **New chat phrases:** their own messages that should warn, and harmless ones that use the same words for something else;
- **Chat trigger words:** words to add or remove for each warning and language.

When the workbook comes back:

```bash
python -X utf8 read_review.py <returned.xlsx>            # lists every change and every problem
python -X utf8 read_review.py <returned.xlsx> --apply    # writes src/chat_phrases.csv and src/chat_terms.csv (only if there is no problem)
python -X utf8 build.py
cd ../../apps/api && php artisan catalogue:import && vendor/bin/pest tests/Feature/Messaging/ChatWarningPrecisionTest.php
```

Then change the trigger words until every phrase passes, and rebuild. A phrase marked OK, changed or added by a reviewer becomes `native`; K-4-06 is done when the build no longer warns that phrases are Claude's draft and the test passes.

The workbook's other sheets are not read back yet: their corrections are applied by hand to `src/`.
