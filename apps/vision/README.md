# The photo reader (`apps/vision`)

A small service that scores photos against lists of words, for the posting form's suggestions (decision D29; the plan is `docs/marketplace-research/AI-PHOTO-SUGGESTIONS.md`). The API sends a new ad's first photos (480 px) and, for each catalogue field with a photo sentence, the English names of its options ("a photo of a {} car" with Toyota, Nissan…). The service answers each field's best five names with two numbers:

- `score`: how the name ranks against the other names (a softmax, summing to 1 over the field);
- `match`: how well the photo fits the sentence on its own (SigLIP's sigmoid, 0 to 1). The softmax names a winner even for a photo with no car in it; `match` is how the API tells (`ai.suggestions.min_match`).

It knows nothing about ads or the catalogue, and decides nothing: the API chooses what to suggest (`apps/api/config/ai.php`). Only the API may call it, with the shared `VISION_TOKEN`; with no token set it refuses everything. Photos are never stored, and never leave the server.

**Model:** SigLIP base (patch 16, 224 px), 8-bit ONNX, from `Xenova/siglip-base-patch16-224` on Hugging Face at a pinned revision; run by `onnxruntime` on the CPU. No PyTorch. Scale 117.33 and bias −12.93 are the model's own (`app/model.py`, read from the published weights). Each photo and each text is run on its own, never in a batch: the 8-bit model scales its numbers over the whole batch, so batched vectors depend on their neighbours (cosine 0.977, measured).

| Measured on the owner's PC, 12 Dec 2026 [O] | |
|---|---|
| Memory with the model loaded and the car labels cached | about 360 MB |
| A text (once per label; then cached in memory) | about 75–90 ms |
| A photo | about 0.4 s |
| A reading of cars once the labels are cached | about 0.4 s for one photo |
| The first reading of cars after a start (about 260 labels) | about 20 s |

## Files

| Path | What it is |
|---|---|
| `app/main.py` | FastAPI: `GET /health`, `POST /v1/classify` (multipart: `spec` JSON and 1–4 `images[]`, JPEG or WebP, 1 MB each) |
| `app/model.py` | Loads the model once; photos and texts to vectors |
| `app/scoring.py` | Pure functions: softmax, mean over photos, `match`, ranking |
| `app/cache.py` | Text vectors kept in memory (8,000 at most) |
| `app/spec.py` | Checks the request's `spec`; anything outside the limits is a 422 |
| `scripts/fetch_model.py` | Downloads the model files into `models/` and checks their sha256 (standard library only) |
| `scripts/evaluate.py` | Accuracy on labelled photos: the gate before the feature is switched on (plan §9) |
| `tests/` | `pytest`; the real model's tests are marked `slow` |

## Run it locally (Windows; drive C: is full, so everything goes on E:)

```bash
python -m venv E:\CHAMIL\tmp\venv-vision
set PIP_CACHE_DIR=E:\CHAMIL\tmp\pip-cache
E:\CHAMIL\tmp\venv-vision\Scripts\python -m pip install -r requirements-dev.txt
E:\CHAMIL\tmp\venv-vision\Scripts\python scripts\fetch_model.py      # once, about 210 MB
set VISION_TOKEN=local
E:\CHAMIL\tmp\venv-vision\Scripts\python -m uvicorn app.main:app --port 8600
```

Then, in the API:

1. In `apps/api/.env`: `VISION_URL=http://127.0.0.1:8600` and `VISION_TOKEN=local`.
2. `php artisan migrate` (the `ai_results` table) and `php artisan catalogue:vision` (the photo sentences).
3. A worker that takes the `ai` queue. `composer dev` does since 13 Dec 2026 (`AppServiceProvider`): restart it if it was started before. Otherwise run `php artisan queue:work --queue=default,ai`.
4. In the back office, Feature flags (`/staff/flags`): "AI features" and "Details suggested from photos" on, each with a reason.
5. Start a **new** ad. Photos uploaded while any of this was missing are never read again, and suggestions are offered only on the first visit to the details step.

A category is read only if its form has a list field with a photo sentence (`vision=` in `data/catalogue/src/fields.py`). A free-text field (the brand and model of heavy machinery, for example) can never be suggested: the reader only picks from a list.

## Tests

```bash
python -m pytest            # fast: scoring, cache, request checks, the endpoint with a stand-in model
python -m pytest -m slow    # the real model (needs scripts/fetch_model.py first)
```

Photos put in `tests/photos/` are run by the slow tests too. **Only the owner's own photos or partners' with their agreement; never photos from ikman or any other site** (plan §3 rule 7). The folder is ignored by git.

## Evaluation (before the feature is switched on)

Put the photos and a CSV in `eval/` (ignored by git): `file,field,expected`, for example `aqua-1.jpg,vehicle_model,toyota_aqua`. With the service running:

```bash
set VISION_TOKEN=local
python scripts/evaluate.py eval/photos.csv --url http://127.0.0.1:8600
```

It prints, per field, top-1 and top-3 accuracy, the mean score of right and wrong answers, and the commonest confusions. The pass marks are in the plan, §9.
