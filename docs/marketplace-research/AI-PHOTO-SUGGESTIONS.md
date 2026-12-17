# Details suggested from photos, self-hosted: assessment and build plan

Written 11 Dec 2026 for the owner, at their request, after they saw ikman.lk fill 7 of 13 fields of a car ad from its photos ("AI Analysis"). It answers: can Marketeka do the same without paying OpenAI or Gemini, and how. It is also the brief for the build: it names every file, so the code can be written from it without research. Marks: **[V]** verified on the source named, **[O]** observed in this repository, **[A]** assumption or recommendation, **[NV]** not verified.

**Status, 12 Dec 2026:** steps 1–6 of §12 are built and tested (§15 lists what changed from this plan while building it). The feature is off (`ai_suggestions`, default off) until the evaluation of §9 passes on the owner's own photos.

Related: `05-advanced-feature-research.md` (AI-01, listing drafts from photos), `10-technical-architecture.md` §9 (the AI rules), `IMPLEMENTATION-BACKLOG.md` K-7-02 to K-7-04, `FEATURE-CATALOG.md` AI-01. This plan brings K-7-04 forward in a smaller, self-hosted form; the decision is D29 in `18-open-questions-and-decisions.md`.

## 1. Summary

- **Yes, without any paid AI service.** Pre-trained open models that match a photo against a list of words (CLIP, SigLIP) run on our own server for free and need no training. We already have the lists: every choice field of the catalogue has its options. For each photo we ask "which of these brands / body types / colours?" and take the answer when it is confident.
- **Not by training our own model.** Teaching a model to tell a Toyota Aqua from a Honda Fit needs tens of thousands of labelled photos per category. We have 303 seeded ads and no labels. That path is months of work and would still be worse than the open models.
- **What the seller gets** [A]: for a car, brand, model (common ones), body type and colour read from the photos; fuel, transmission and body type then follow from the model by a lookup table (every Aqua is a hybrid automatic hatchback). Together that is 5–7 of a car ad's fields, close to ikman's 7 of 13. The seller checks every suggestion; nothing posts on the model's word (10 §9 rule 2).
- **Where it helps and where it does not:** vehicles most; phones and electronics a little (brand); property and land almost nothing (a photo of a house does not say how many bedrooms or perches). The description is **not** written by AI in this build: ikman's generic paragraph ("a fantastic option for anyone looking for a reliable car") makes every ad read the same, and our form already suggests the title from the fields.
- **Sinhala and Tamil are not a risk here.** The model only picks an option; the website shows that option in the seller's language from the catalogue, as it does today. The language test the blueprint demands for AI prose (Q30) is not needed for this.
- **Cost:** about 1.2 GB of memory and a few seconds of CPU per ad on the server we already run (§8). No key, no vendor, no personal data leaving the server.

## 2. What ikman does, and what this plan builds

| ikman's step (observed on its posting screen, 11 Dec 2026) [O] | This plan |
|---|---|
| "Upload photos → AI Analysis → Review Listing" | Photos are uploaded on step 2 as today; by the time the seller reaches step 3 (details) the suggestions are there, or arrive within seconds |
| Condition, brand, model, transmission, fuel, body type filled; year, engine, mileage, price left empty | Brand, model, body type, colour from the photos; fuel, transmission, body type from the model (§6). Condition is **not** suggested: "new or used" from a photo is a guess [A]. Year, engine, mileage and price are never suggested |
| "7/13 inputs generated using AI. Review the AI analysis below and edit if needed." | "We read your photos and filled {n} details. Check them before you continue." Each filled field is marked "Suggested from your photos" |
| A generic AI description | None. The title is suggested from the fields as today (`suggestTitle`, `apps/web/src/lib/posting/form.ts`) |
| Behind it: almost certainly a paid vision model [NV] | An open model on our server (§5) |

## 3. Rules this build keeps

From `CLAUDE.md` and `10` §9, restated for this feature:

1. **AI output is a suggestion.** It fills only fields the seller has not filled; the seller can change every one; the API checks the saved values with `AttributeRules::check()` exactly as typed values are checked. A suggestion that is not a valid option is discarded, never shown (10 §9 rule 3).
2. **Category fields are data, not code.** Which fields can be read from a photo, and with what prompt, is data on the attribute (`vision_prompt`, §6). What follows from an option is data on the option (`implies`, §6). There is no `if ($category === 'cars')` anywhere.
3. **Kill switches.** The existing `ai` flag (`config/features.php`, default off) and a new `ai_suggestions` flag. Off: nothing is queued, the website shows nothing, every flow works (10 §9 rule 4).
4. **Every run is logged** in `ai_results` with the model, the output, and what the seller did with each suggestion (10 §9 rule 6). That is how we will know whether it is worth keeping.
5. **No personal data leaves the server.** The model runs in our own container on our private network. Photos have no metadata by then (`ImageProcessor`). If a vendor is ever put behind the same interface, 10 §9 rule 5 applies (processor listed under PDPA).
6. **Every user-facing string in en, si and ta**; the module boundaries of `apps/api/.ai/rules/modules.md`; the API contract rules of `api.md` (`composer openapi`, then `npm run api:types`).
7. **No photos from ikman or any other site are used** to test or tune this, ever: copyright, and their watermark would bias the result. Test photos are the owner's own or partner dealers' with their agreement (§9).

## 4. Architecture

```mermaid
flowchart LR
    P[Seller uploads photos<br/>step 2] --> PP[ProcessPhoto job<br/>Listings] --> E[DraftPhotoReady event<br/>Listings\Events]
    E --> L[Listener, AI module] -->|15 s, one run per burst| J[SuggestDraftValues job<br/>queue "ai"]
    J -->|thumbnails + labels| V[vision service<br/>apps/vision · Python · SigLIP on ONNX]
    V -->|ranked scores per field| J
    J --> I[Apply option implications<br/>Catalogue data]
    I --> R[(ai_results)]
    W[Details step, website] -->|GET /posting/drafts/{id}/suggestions| R
    W -->|PATCH details| S[Listings saves values] --> O[DraftDetailsSaved event] --> R2[AI records accepted / edited / rejected]
```

Four pieces, each small:

| Piece | Where | What it does |
|---|---|---|
| The vision service | `apps/vision/` (new), image `deploy/vision.Dockerfile`, compose service `vision` | Takes photos and lists of words, returns scores. Knows nothing about ads or the catalogue |
| Catalogue data | `data/catalogue/src/fields.py`, new `defaults.py`, `build.py`; a Catalogue migration and the import | `vision_prompt` on attributes; `implies` on options |
| The AI module | `apps/api/app/Modules/AI/` (exists, empty) | The listener, the job, the HTTP client, the result table, the suggestions endpoint, the outcome |
| The website | `apps/web/src/components/post/DetailsForm.tsx`, `FieldInput.tsx`, `lib/api/posting.ts`, dictionaries | Fetches suggestions on the details step, fills empty fields, marks them |

## 5. The vision service (`apps/vision`)

**Model** [A]: SigLIP base, patch 16, 224 px (`google/siglip-base-patch16-224`), in ONNX form from the `Xenova/siglip-base-patch16-224` repository on Hugging Face, which publishes ready ONNX files (`onnx/vision_model_quantized.onnx`, `onnx/text_model_quantized.onnx`, about 100 MB together, plus `tokenizer.json`) [NV: file names and sizes to confirm when the Dockerfile is written]. SigLIP does zero-shot matching better than the original CLIP at the same size [NV]. Fallback if the ONNX files are not there: `Xenova/clip-vit-base-patch32`, same shape of files. No PyTorch anywhere: the image runs `onnxruntime` (arm64 wheels exist [NV]), `tokenizers`, `numpy`, `pillow`, `fastapi`, `uvicorn`.

**Files**

```
apps/vision/
  app/main.py            FastAPI: GET /health, POST /v1/classify
  app/model.py           loads the two ONNX sessions and the tokenizer once; embeds images and texts
  app/scoring.py         pure functions: softmax over labels, mean over photos, ranking (unit-tested)
  app/cache.py           text embeddings cached in memory by sha256(prompt + label); the lists rarely change
  tests/test_scoring.py  unit tests with fake embeddings
  tests/test_api.py      the endpoint with the model mocked
  tests/test_model.py    marked slow: the real model on the photos in tests/photos/ (skipped when the folder is empty)
  scripts/evaluate.py    accuracy on a labelled folder (§9)
  requirements.txt       pinned
  README.md              how to run it locally and what it is
```

**Contract** (the API is the only caller; a shared token keeps anything else out):

`POST /v1/classify`, header `Authorization: Bearer <VISION_TOKEN>`, multipart: `spec` (JSON) and `images[]` (1 to 4 files, JPEG or WebP, each at most 1 MB; larger or more is 422).

```json
{ "fields": {
    "vehicle_brand": { "prompt": "a photo of a {} car", "labels": ["Toyota", "Nissan", "Honda"] },
    "vehicle_model":  { "prompt": "a photo of a {}",     "labels": ["Toyota Aqua", "Toyota Axio", "Nissan Leaf"] }
} }
```

Answer:

```json
{ "model": "siglip-base-patch16-224/onnx-int8", "photos": 3, "ms": 1840,
  "fields": {
    "vehicle_brand": [ { "label": "Toyota", "score": 0.83 }, { "label": "Honda", "score": 0.07 } ],
    "vehicle_model":  [ { "label": "Toyota Aqua", "score": 0.61 }, { "label": "Toyota Vitz", "score": 0.22 } ]
} }
```

Scoring: for each field, the text embedding of `prompt.format(label)` for every label; for each photo, the image embedding; the score of a label is the softmax (with the model's own logit scale) over the field's labels, averaged over the photos; the top 5 are returned. **Thresholds are not the service's business**: it returns scores, and the API decides (§7). One request at a time (`uvicorn --workers 1`, `OMP_NUM_THREADS=2`); a second request waits. Expected time on the Oracle A1 (2 ARM cores): 2–6 s for 4 photos [A]; the text embeddings are computed once per label list and then come from the cache, so a request is mostly the 4 image embeddings.

`GET /health` answers `{"ok": true, "model": "..."}` once the model is loaded; the compose healthcheck uses it.

**Local run (Windows, drive C: is full):** `python -m venv E:\CHAMIL\tmp\venv-vision`, `pip install -r requirements.txt` with `PIP_CACHE_DIR=E:\CHAMIL\tmp\pip-cache`, model files downloaded once into `apps/vision/models/` (git-ignored) by `scripts/fetch_model.py`, which checks their sha256; then `uvicorn app.main:app --port 8600`. The API's `.env`: `VISION_URL=http://127.0.0.1:8600`, `VISION_TOKEN=local`.

## 6. Catalogue data: what a photo can say, and what follows

Two new pieces of data, both in the pack and both imported like everything else (`modules.md` "Reference data").

**`vision_prompt` on an attribute** (`fields.py`: `attr(..., vision="a photo of a {} car")`; `attributes.csv` and `catalogue.json` gain the column; Catalogue migration adds `attributes.vision_prompt` nullable string(120); `catalogue:import` fills it; `Catalogue\Contracts` field DTO gains `visionPrompt`). Only `select` and `dependent_select` attributes with a prompt are asked. The first set [A], to be kept or dropped by the evaluation in §9:

| Attribute | Prompt | Labels sent |
|---|---|---|
| `vehicle_brand` | `a photo of a {} car` | The English option labels, without "Other" |
| `vehicle_model` (depends on brand) | `a photo of a {}` | Every brand–model pair as "Toyota Aqua"; the pair's brand becomes the brand suggestion when the pair is confident |
| `motorbike_brand` / `motorbike_model` | `a photo of a {} motorbike` / `a photo of a {}` | As above |
| `three_wheeler_brand` / `three_wheeler_model` | `a photo of a {} three-wheeler` / `a photo of a {}` | As above |
| `body_type` | `a photo of a {} car` | "hatchback", "saloon / sedan", … as written |
| `colour` | `a photo of a {} vehicle` | |
| `bike_type` | `a photo of a {}` | |
| `machinery_type` (added 13 Dec 2026, §15) | `a photo of a {}` | "Excavator", "Four-wheel tractor", "Two-wheel tractor (land master)", … as written |
| `property_type` | `a photo of a {}` | "house", "villa", "apartment", … — try; likely weak [A] |

Not asked: `condition` (new or used is a guess from a photo), `fuel` and `transmission` (not visible; they follow from the model), anything numeric, dates, text. Phones have brand and model lists (`mobile_brand`, `mobile_model`) but are left out of the first set: from the back most phones look alike and the model is in small print [A]; they can get a prompt after the evaluation, as can `appliance_brand`. A dependent select's labels are built by the API from the parent's and the child's English labels; the prompt belongs to the child.

**`implies` on an option** (new `data/catalogue/src/defaults.py`, written by model name, for example `("toyota", "Aqua"): dict(fuel="hybrid", transmission="automatic", body_type="hatchback")` under `"vehicle_model"`; `build.py` turns the name into the option key `toyota_aqua`; `options.csv` and `catalogue.json` gain an `implies` column (JSON); Catalogue migration adds `attribute_options.implies` JSON nullable; the import fills it; the field DTO's options carry it). Rule for the data [A]: fill a value only where it holds for nearly every unit of that model on Sri Lankan roads (every Aqua, Prius, Vezel is a hybrid automatic; a Vitz is petrol; an Axio is automatic but its fuel is left blank because both exist). Motorbikes have no gearbox field: their models imply `fuel` and `bike_type` (a Dio is a scooter); three-wheelers imply `fuel` and `stroke`. `engine_cc` is left out of the first version entirely: most models come with more than one engine, and sellers know their own. Implied values are select options only. The file's header says, as `brands.py` does, that it is Claude's general knowledge, not verified, and that staff correct it when they find it wrong; the review workbook's *Brands & models* sheet shows it ("Follows from the model") for the market reviewer. (The back-office attribute editor does not show `implies` or `vision_prompt` in this build [A]: change them in the pack and run `php artisan catalogue:vision`, which loads only these two columns and is safe after staff edits, unlike `catalogue:import`.)

**Status (11 Dec 2026): built** (step 1 of §12). `build.py` refuses: a prompt on a field that is not a single choice, private or fixed; a prompt without exactly one `{}`, not English, or over 120 characters; an implied value on an unknown model, of an unknown or non-select field, not one of its options, or not offered by any category that has both fields (a Hilux's "pickup" exists only on the SUV form). The import checks the shape again (`ImportPhotoHints`). The form DTO gives `FieldDefinition::$visionPrompt` (only for a public `select` or `dependent_select`) and `FieldOption::$implies`. First data: 10 fields with a prompt, 200 models with implied values.

Applying implications is the AI module's job in this build: after the photo suggestions, for each suggested option with `implies`, the implied values are added as suggestions marked `source: "implied"`, never over a value the seller gave or the photos suggested. Applying them when a seller picks a model by hand (no photos) is a small later addition to `change()` in `form.ts`, not part of this build.

## 7. The AI module (`apps/api/app/Modules/AI`)

`config/modules.php` already lists the module with `depends_on: ['Listings', 'Catalogue']` and the table `ai_results` [O]. It may use Listings and Catalogue only through their `Contracts\` and `Events\` [O, modules.md rule 1]. The architecture test enforces this; do not add edges.

**Listings gives it two things** (both small additions to Listings, public by design):

- `Listings\Events\DraftPhotoReady { string $draftPublicId }`, dispatched at the end of `DraftPhotos::processed()` (`Actions/DraftPhotos.php` line 187) whenever a photo becomes ready, whatever the step.
- `Listings\Events\DraftDetailsSaved { string $draftPublicId, array $values }`, dispatched where `PATCH /posting/drafts/{id}` saves `details` (the action behind it; find it by the route).
- `Listings\Contracts\Drafts` with `find(string $publicId): ?DraftFacts` (`DraftFacts`: `publicId`, `userId`, `categoryId`, `adType`, `isNew` (no `listing_id`), `values` as stored) and `readyThumbnails(string $publicId, int $max): list<string>` (the bytes of the first `$max` ready photos' 480 px thumbnails, cover first, read through `PhotoFiles`).

**The module's own files**

```
AI/
  Listeners/QueueSuggestions.php      on DraftPhotoReady: if ai and ai_suggestions are on, the draft is new, and
                                      Cache::add("ai:suggest:{id}", 1, 15 s) succeeds, dispatch SuggestDraftValues
                                      ->onQueue(config('ai.suggestions.queue'))->delay(15 s). The lock makes a
                                      burst of five photos one run.
  Jobs/SuggestDraftValues.php         timeout 40 s, tries 2. Reads the draft and its thumbnails through Drafts,
                                      builds the label lists (BuildLabels), calls the service (VisionClient),
                                      applies thresholds and implications, writes one AiResult. Nothing to
                                      suggest: an AiResult with an empty output, so the website stops waiting.
  Actions/BuildLabels.php             from Catalogue's form for the draft's category and ad type: the fields with
                                      a vision_prompt, their English labels, the pairs for dependent selects,
                                      and the option keys behind each label.
  Actions/VisionClient.php            Http::withToken(...)->timeout(...)->attach(...)->post(); failures throw
                                      so the job retries once; the service down is logged, never shown.
  Actions/ChooseSuggestions.php       pure: scores -> accepted suggestions by min_confidence and min_margin;
                                      pairs -> brand and model; implications; never a field the seller filled.
  Listeners/RecordOutcome.php         on DraftDetailsSaved: compares the saved values with the latest result's
                                      suggestions; per field accepted / edited / rejected; sets human_outcome.
  Models/AiResult.php                 table ai_results (11 §12): id, subject_type, subject_id, task,
                                      model, input_tokens, output_tokens, cost_micro_usd, output (json),
                                      confidence, human_outcome, created_at. Migration in AI/Database/Migrations.
  Http/Controllers/DraftSuggestionsController.php   GET /api/v1/posting/drafts/{id}/suggestions
  Http/Resources/SuggestionsResource.php
  Contracts/DraftSuggestions.php      the interface the controller and tests use
  lang/{en,si,ta}/ai.php              nothing user-facing in this build beyond the feature flag labels, which
                                      live in lang/{en,si,ta}/features.php
```

**The result's `output`** (JSON), one row per run, the newest wins:

```json
{ "photos": 3,
  "fields": {
    "vehicle_brand": { "value": "toyota", "score": 0.83, "source": "photo" },
    "vehicle_model": { "value": "toyota_aqua", "score": 0.61, "source": "photo" },
    "fuel":          { "value": "hybrid", "source": "implied", "from": "vehicle_model" },
    "transmission":  { "value": "automatic", "source": "implied", "from": "vehicle_model" },
    "body_type":     { "value": "hatchback", "score": 0.71, "source": "photo" }
  },
  "outcome": { "vehicle_brand": "accepted", "vehicle_model": "edited", "fuel": "accepted" } }
```

`confidence` is the mean score of the photo suggestions; `model` is the service's model string; the token and cost columns are 0 for a self-hosted model.

**The endpoint** `GET /api/v1/posting/drafts/{id}/suggestions` (member auth, the draft must be the member's; rate limit `posting_suggestions` in `config/limits.php`, 30 a minute [A]):

```json
{ "data": { "status": "ready", "photos": 3,
            "fields": { "vehicle_brand": { "value": "toyota", "source": "photo" }, "fuel": { "value": "hybrid", "source": "implied" } } } }
```

`status`: `off` (a flag is off), `pending` (ready photos, no result yet, and the lock or a queued job exists), `ready`, `none` (a run found nothing). Scores are not sent to the website: they would invite showing percentages, which mislead. Errors use the ApiError format as everywhere.

**Thresholds** (`config/ai.php`, new) [A]: `suggestions.min_confidence` 0.45, `suggestions.min_margin` 0.15 (top score minus the second), `suggestions.max_photos` 4, `suggestions.queue` `ai`, `suggestions.timeout` 25 s, `service.url` and `service.token` from `VISION_URL` and `VISION_TOKEN`. Tune after §9.

**Flags:** `ai` stays as it is; add `ai_suggestions` (`default` false, `public` true) with labels in `lang/{en,si,ta}/features.php`. The website reads it from `GET /meta` as it reads `business_accounts`.

**The queue:** the deploy's two workers run `queue:work` on the default queue [O, compose.yaml]. Change their command to `--queue=default,ai` so photo processing always goes first and a slow vision call never delays a photo. Locally the same.

**A stats command** `php artisan ai:suggestions-report [--days=30]`: per field, how many suggested, accepted, edited, rejected; the one number the owner needs to decide whether to keep the feature or widen it [A]. A back-office screen can come later.

## 8. The website

On the details step (`DetailsForm.tsx`), when `meta.features.ai_suggestions` is on and the draft is new:

1. On mount, `GET /posting/drafts/{id}/suggestions`. While `pending`, poll every 5 s, at most 6 times (the photos' own polling in `PhotosStep.tsx` is the pattern). The form is usable throughout; a quiet line under the heading says "Reading your photos…" (`aria-live="polite"`).
2. On `ready`: fill every suggested field that is empty in `values` and not in `touched`; mark those keys in a `suggested` set; show the banner "We read your photos and filled {count} details. Check them before you continue." The title then follows from `suggestTitle` as today. On `none` or `off`: nothing is shown, ever.
3. `FieldInput` takes `suggested?: boolean` and, when true, shows "Suggested from your photos" under the field in the hint's place (the hint still shows after it). A field the seller changes leaves the set.
4. Typing saved by autosave (`useAutosave`) includes the filled values, so the suggestions survive a reload like typed values do; they are not fetched again when `typed.values` already has them.
5. The suggestions are never written to the draft by the website on their own: they reach the API only when the seller saves the step, as values, through the same `PATCH` and the same checks.

Dictionary keys, `post.details.suggestions` (en below; si and ta drafted in the same change, marked [A] for native check): `reading` "Reading your photos…", `filled` "We read your photos and filled {count} details. Check them before you continue.", `tag` "Suggested from your photos".

Tests (Vitest, the existing render-to-markup pattern): the tag shows on a suggested field and not on others; the banner wording; `pointOf`-style unit tests for the "fill only empty, untouched fields" rule (pull it into `lib/posting/suggestions.ts` as a pure function so it is testable without a DOM). Run `npm run api:types` after the OpenAPI change; the contract check fails otherwise.

## 9. The evaluation gate, before the flag goes on

10 §9 rule 1 and K-7-03 ask for a test before any model is trusted. For this feature it is small:

1. **Photos:** 60–100 photos the owner takes or partner dealers give with their agreement: cars, SUVs, vans, motorbikes, three-wheelers, a few houses and lands. Each with its truth in a CSV (`file, field, expected option key`). Never from ikman or another site (§3 rule 7). Kept out of git (`apps/vision/eval/`, ignored) or, if the owner agrees, a small set committed for the slow test.
2. **Run:** `python scripts/evaluate.py eval/photos.csv --url http://127.0.0.1:8600` prints, per field, top-1 and top-3 accuracy, the mean score of right and wrong answers, and the commonest confusions.
3. **Pass marks** [A]: brand top-1 ≥ 80%; body type ≥ 75%; colour ≥ 85%; model top-1 ≥ 50% with top-3 ≥ 75% (models are hard; a wrong model that the seller must change is worse than no model). A field under its mark is dropped from the prompts (data, not code) or its threshold raised until its shown suggestions are right 9 times in 10.
4. **Then** `ai` and `ai_suggestions` on in the back office; watch `ai:suggestions-report` for the first weeks. If sellers reject more than a third of a field's suggestions, drop it.

## 10. Deploy

- `deploy/vision.Dockerfile`: `python:3.12-slim` (arm64), `pip install -r apps/vision/requirements.txt`, the model files fetched at build by `scripts/fetch_model.py` with sha256 checks (pinned URLs), `USER` unprivileged, `EXPOSE 8000`, `CMD uvicorn app.main:app --host 0.0.0.0 --port 8000 --workers 1`.
- `deploy/compose.yaml`: service `vision` on `internal` only, no published port, `mem_limit: 1536m`, `cpu_shares: 256` (like the queue workers: pages first), `environment: VISION_TOKEN, OMP_NUM_THREADS=2`, healthcheck on `/health` with `start_period: 90s` (the model loads slowly on first start). The API containers get `VISION_URL: http://vision:8000`. The queue workers' command gains `--queue=default,ai`.
- `deploy/.env.example` and `apps/api/.env.example`: `VISION_TOKEN=` (generated by `setup.sh` like the other secrets [A]), `VISION_URL`.
- `HOSTING-ORACLE-CLOUD.md` memory table: add "Vision service: 1.2 GB", total about 8.4 GB of 12 [A]. CPU: the job runs after a seller's photos, bursty, a few seconds; with `cpu_shares` it yields to pages.
- `CLAUDE.md` layout table: a row for `apps/vision`.

## 11. Tests and checks (every change comes with tests)

| Where | Tests |
|---|---|
| `apps/vision` | `pytest`: scoring (softmax, mean over photos, ranking), spec validation (too many images, bad JSON → 422), the endpoint with a mocked model, the slow real-model test on bundled photos when present |
| `apps/api` Pest | `BuildLabels` from the real catalogue (cars: brand labels without "Other", brand–model pairs; a category without prompts gives nothing); `ChooseSuggestions` (thresholds, margin, pairs → brand and model, implications never over a given value, invalid option dropped); the job end to end with `Http::fake()` for the service, writing `ai_results`; the listener's lock (five events, one job); flags off → no job, endpoint `off`; the endpoint for another member's draft → 404 as the draft routes do; `RecordOutcome` (accepted / edited / rejected); the architecture test still passes (AI touches only Contracts and Events); `catalogue:import` fills `vision_prompt` and `implies`; `ai:suggestions-report` |
| `apps/web` Vitest | §8 |
| Data | `cd data/catalogue && python -X utf8 build.py`; then `php artisan catalogue:import` on the dev database |
| Before finishing | `composer openapi` then `npm run api:types`; `composer check`; `npm run check` in apps/web; `npm run check` in apps/api (the features list in the back office gets the new flag) |

## 12. Build order (for the coding sessions)

Each step ends with its tests green; targeted tests while working, the full checks at the end of step 6. Estimated effort [A]: about five sessions.

1. **Data (½ session). Done 11 Dec 2026.** `fields.py` prompts, `defaults.py`, `build.py` columns and checks, rebuild; Catalogue migration (`2026_12_11_100000_add_photo_hints_to_catalogue`), import (`ImportPhotoHints`, also `catalogue:vision` on its own), DTO fields; `CatalogueCache` key format raised (cached forms of the old shape are never read back); Pest in `CatalogueImportTest` and `AttributesEditorTest`. On a server: migrate, then `php artisan catalogue:vision`.
2. **Vision service (1 session). Done 12 Dec 2026.** `apps/vision` as in §5, plus `match` (§15); 70 pytest tests, 12 of them on the real model. Run locally and called from the API's `VisionClient`. Not yet tried on real car photos: the only photos on the development machine carry ikman's mark and were not used (§3 rule 7); that is step 7.
3. **Listings additions (½ session). Done 12 Dec 2026.** `DraftPhotoReady`, `DraftDetailsSaved`, `Contracts\Drafts` (`EloquentDrafts`), `DraftFacts` with `readyPhotos`; `tests/Feature/Listings/DraftsContractTest.php`.
4. **AI module (1½ sessions). Done 12 Dec 2026.** As §7, plus `min_match` and `AIRetention` (12 months); `tests/Feature/AI/` (20 tests).
5. **Website (1 session). Done 12 Dec 2026.** `lib/posting/suggestions.ts` (+ tests), `DetailsForm`, `FieldInput` (a "Suggested from your photos" badge), the details page reads the flag from `/meta`; dictionaries in en, si, ta.
6. **Deploy and docs (½ session). Done 12 Dec 2026.** `deploy/vision.Dockerfile` (not yet built in Docker [NV]), the `vision` service in `compose.yaml`, `VISION_TOKEN` made by `init-env.sh`, `deploy.sh` runs `catalogue:vision`, the HOSTING memory table, `CLAUDE.md`, `apps/vision/README.md`.
7. **Evaluation (owner + ½ session).** §9, then the flags.

## 13. Decisions taken in this plan [A], to confirm or change

| # | Decision | Why |
|---|---|---|
| 1 | Self-hosted open model (SigLIP ONNX), no vendor | The owner's request; no cost, no key, no data leaving the server; Sinhala and Tamil untouched |
| 2 | Zero-shot matching against catalogue options, not a trained model and not a vision LLM | Works today with no labelled data; a 3B vision LLM on CPU takes 30–90 s a photo and 4 GB, which the free A1 cannot spare (§14) |
| 3 | Suggestions only for `select` fields with a `vision_prompt`; condition, numbers and text never | Honest accuracy; a wrong suggestion costs the seller more than an empty field |
| 4 | Implications are option data (`implies`), applied by the AI job in this build | Most of ikman's "7 of 13" is this lookup, not vision |
| 5 | New ads only; existing ads' edits get no suggestions | Edits already have values; less noise |
| 6 | The service is dumb (scores only); thresholds live in `config/ai.php` | One place to tune; the service never needs a redeploy for a policy change |
| 7 | No scores shown to sellers | Percentages invite false trust |
| 8 | Queue `ai` after `default` on the same workers | Photos first; no new worker container |
| 9 | Evaluation on the owner's and partners' photos before the flag goes on; never scraped photos | 10 §9 rule 1; copyright |
| 10 | `catalogue:vision` loads only the prompts and implied values (taken in step 1) | Production's catalogue will have staff edits, and `catalogue:import` then refuses; these two columns are not edited in the back office, so loading them alone is safe |
| 11 | No `engine_cc` in the implied values yet; phones not in the first set (taken in step 1) | Most models have more than one engine; phones look alike from the back. Both can be added as data after §9 |

Open for the owner: (a) who gathers the 60–100 evaluation photos and when; (b) whether a small set of them may be committed for the slow test; (c) whether to show suggestions on property ads at all if `property_type` fails the gate (then only vehicles, by data).

## 14. Not in this build, for later

| Option | What it would add | Condition and cost |
|---|---|---|
| A small open vision-language model (Qwen2.5-VL 3B or Gemma 3 4B, llama.cpp) behind the same `VisionClient` | Model and year of less common cars, trim, a factual description draft | 30–90 s a photo on CPU and about 4 GB [A]: a second free A1 machine or a paid GPU hour; the Q30 language test for any prose in si or ta |
| Gemini's free tier behind the same interface | ikman-level answers fastest | Photos leave the server (a processor under PDPA, 10 §9 rule 5); daily limits that can change; Google may use free-tier data [NV] |
| Image quality checks (AI-02, K-7-05) | Blur, darkness, screenshots, phone numbers written on photos | Blur and darkness need no model: **built 17 Dec 2026** as advice to the seller (`App\Shared\Media\ImageQuality`, asked for by `ProcessPhoto`; `IMPLEMENTATION-BACKLOG.md`, note K-7-05). Numbers in photos need OCR |
| Applying `implies` when a seller picks a model by hand | Fuel and transmission filled without photos | A few lines in `form.ts` once the field DTO carries `implies` to the website |

## 15. As built (12 Dec 2026): what changed from the plan

| # | Change [A unless marked] | Why |
|---|---|---|
| 1 | The service also returns `match` per label: SigLIP's own sigmoid (scale 117.33, bias −12.93, read from the published weights [V]). The API suggests only when the best label's match is at least `ai.suggestions.min_match` (0.001 to start) | The softmax always names a winner. A plain red picture with no car in it got "Coupé" at 0.48, which passed both thresholds; its match is 0.0000, a crude drawing of a car's about 0.03 [O]. §9 sets the floor from real photos: `evaluate.py` prints the lowest match of right answers and the highest of wrong ones |
| 2 | Each photo and each text is run through the model on its own, never in a batch | The 8-bit model scales its numbers over the whole batch: the same text gave vectors with a cosine of 0.977 alone and in a batch [O], so cached vectors would not have matched fresh ones. Alone is not slower (a batch is padded to the longest text) |
| 3 | Timeouts: the reader 60 s (`VISION_TIMEOUT`), the job 75 s, under the queue's `retry_after` of 90 s | The first reading of a category after the service starts embeds all its labels: about 20 s for cars on a PC [O], more on two ARM cores. Then about 0.4 s |
| 4 | Memory cap of the `vision` container 768 MB, not 1.5 GB | It uses about 360 MB with the model loaded and the car labels cached [O, PC] |
| 5 | "Other" options (`other`, `<brand>_other`) are never sent as labels: recognised by their key | A photo never shows "other". The one rule read from a key, in `BuildLabels::isOther()` |
| 6 | A model whose brand disagrees with the brand read on its own is dropped; a model of another brand than the seller's chosen one too | A wrong model is worse than none (§9) |
| 7 | The website asks for suggestions only on a first visit to the details step (no typing saved, no details saved) | After a reload the autosaved values come back with the suggestions in them; the marks do not, which is acceptable |
| 8 | The subject of an `ai_results` row is the draft's public id (`subject_id` string(32)), not a number | Other modules know a draft by its public id (`Listings\Contracts\Drafts`). The row holds option values and scores only: no photo, text or personal data; kept 12 months (`retention.ai_results`) |
| 9 | A reader that is down never fails a photo: on a `sync` queue the run happens inside photo processing, so the listener catches and logs | A test proves the photo is still ready and the website is told `none` |
| 10 | `colour` is shared by vehicles and phones, so phones get a colour suggestion with the vehicle sentence ("a photo of a {} vehicle") | The prompt belongs to the attribute, not to the category. Every label shares the sentence, so the colour word decides. If §9 shows it wrong for phones, a per-category prompt is a data change |
| 11 | Rate limit `posting_suggestions`: 30 a minute per member | The step asks every 5 s while photos are read, at most 6 times |
| 12 | **13 Dec 2026:** `machinery_type` gets a photo sentence, so heavy machinery and tractors get their machine type (excavator, backhoe, two- or four-wheel tractor, forklift, roller, crane, harvester) | The owner tried tractor photos and got nothing: no field of that category had a sentence. The types look very different from each other, which suits the model [A]; §9 should include a few machines. Their brand and model stay free text, so they are never suggested; a brand list for machinery would be a catalogue change |
| 13 | **13 Dec 2026:** `composer dev`'s worker takes `default,ai`, as the server's does (`AppServiceProvider`, `tests/Feature/Platform/DevQueueTest.php`) | Laravel's own dev worker takes `default` only, so on a developer's PC the reading job was queued and never run |

Still open for the owner: §13 (a)–(c), and the photos for §9. The photos on the development machine (`apps/api/storage/app/media`) carry ikman's mark; they were not used, and should not be used to seed or test anything.
