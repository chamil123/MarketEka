# Marketeka — working rules

A trilingual (English, Sinhala, Tamil) classifieds marketplace for Sri Lanka. The plan, requirements and decisions are in `docs/marketplace-research/`. Start with its `README.md`. `18-open-questions-and-decisions.md` §0 records what the owner has decided.

## Layout

| Path | What it is |
|---|---|
| `apps/api` | Laravel 13 (PHP 8.4): the `/api/v1` API and the back office (Inertia 3 + React, under `/staff`; rules in `.ai/rules/backoffice.md`). Modular monolith. Read `apps/api/CLAUDE.md` and `apps/api/.ai/rules/` before changing it |
| `apps/vision` | The photo reader (D29): a small Python service (FastAPI, SigLIP on onnxruntime) that scores photos against the catalogue's words for the posting form's suggestions. Only the API calls it. Read its `README.md`; tests: `python -m pytest` |
| `apps/web` | Next.js 16 public site over the API. Read `apps/web/AGENTS.md`: this Next.js differs from older versions, and its docs are in `node_modules/next/dist/docs/` |
| `data/catalogue`, `data/locations`, `data/policy` | Seed data (categories and fields, places, rule codes, safety texts and help pages). Generated: edit `src/`, run `build.py`, never edit `out/` or the workbooks by hand. Once staff edit the catalogue in the back office, the database is the source of truth and `catalogue:import` refuses to overwrite it |
| `deploy/` | The site on one server: Docker Compose, the API and website images, setup and deploy scripts. Plan: `docs/marketplace-research/HOSTING-ORACLE-CLOUD.md`; steps: `deploy/README.md`. Settings live in `deploy/.env` on the server, never committed |
| `spikes/` | Phase 0 experiments (search engine, ad-page performance). Not production code |
| `docs/` | The research blueprint |

## Product rules that code must keep

They come from `08-product-requirements-document.md` §10 and the trust design.

- **Staff never edit a seller's ad.** They approve, return with a rule code, or remove with a rule code (BR6, BR7); the rules are Catalogue's `RuleCodes`, loaded from `data/policy`. Back-office screens have no edit controls for ad content. An ad's status changes only through Listings' `ListingStateMachine` (it keeps the history and audits staff decisions).
- **Every staff action goes into the audit log** (`AuditLog::record()`, with a label in three languages); sensitive ones need a reason; the log is append-only.
- **Every user-facing string exists in en, si and ta.** No hard-coded English in templates or API messages. The user's own text is stored as written, with its detected language.
- **Category fields are data, not code.** Forms, filters and ad pages are generated from the catalogue tables (the website's form: `apps/web/src/lib/posting/form.ts`). Never write per-category screens or `if ($category === 'cars')`. Ad field values and filters are checked only by `Catalogue\Contracts\AttributeRules` (one engine for the API, the back office and, later, posting and search).
- **We never send links by chat or SMS and never ask for a one-time code** (BR11). Staff tools must not make either possible. Every message goes through `App\Shared\Messaging\Notifier`, which refuses links by SMS or WhatsApp and logs each send without its text.
- **No marketing message without recorded consent** (BR10). Transactional and marketing messages are separate classes. The Notifier reads Identity's `ConsentLedger` at send time; the ledger is append-only.
- **No money moves between users** (BR14). Billing only sells Marketeka's own products.
- Prices are whole rupees (integers). Times are stored in UTC and shown in Asia/Colombo. Use the shared helpers on both sides, never ad-hoc formatting:
  - API: `apps/api/.ai/rules/i18n.md`.
  - Website: `apps/web/src/i18n/` (`format.ts`, `text.ts`, typed dictionaries in `dictionaries/`).
- Every public page lives under `/en`, `/si` or `/ta` with the same sub-path in each, and gets `alternatesFor()` metadata (hreflang). One web font on public pages, and only this one: Plus Jakarta Sans ExtraBold, English letters only (12 KB, `apps/web/src/fonts`), for English headings (decision D22). Sinhala, Tamil and all body text use the phone's own fonts. Build screens from `apps/web/src/components/ui` (rules in `apps/web/AGENTS.md`).
- Personal data follows the retention rules in `11-database-design.md`. Photos are stored without location metadata: every upload is re-encoded by `App\Shared\Media\ImageProcessor` (tested with a GPS photo), and an original is never kept or served.

## Engineering rules

- **Module boundaries:** `apps/api/.ai/rules/modules.md`. The architecture tests enforce them; do not weaken a test to make a change pass.
- **The API is one versioned contract** (`/api/v1`): `apps/api/.ai/rules/api.md`. After any API change, run `composer openapi` in apps/api, then `npm run api:types` in apps/web. Contract checks on both sides fail when either is stale. Errors always use the ApiError format; never hand-build error JSON.
- Every change comes with tests. Run the checks before finishing:

  ```bash
  cd apps/api && composer check        # pint, phpstan level 6, pest (incl. architecture and contract tests)
  cd apps/api && npm run check         # back office: TypeScript, Vitest, build
  cd apps/web && npm run check         # API contract, TypeScript, Vitest, production build
  cd data/<pack> && python -X utf8 build.py
  cd apps/vision && python -m pytest  # the photo reader; -m slow too, once scripts/fetch_model.py has run
  ```

- Rate limits, feature flags and settings are configuration (`config/limits.php`, `features.php`, `settings.php`); see `apps/api/.ai/rules/api.md`. Never hard-code a limit or a switch.
- Never commit secrets (`.env`, keys, credentials). Commit only when the owner asks.
- Mark claims in docs as the blueprint does: **[V]** verified, **[O]** observed, **[A]** assumption, **[NV]** not verified.
