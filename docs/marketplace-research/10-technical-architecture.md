# 10 — Technical architecture

Version 1.1, 25 Nov 2026. **Revised after the owner's decisions (`18-open-questions-and-decisions.md` §0):** a Next.js public site over a Laravel API, a back office in Laravel + Inertia + React, MySQL, and the code written with Claude Code. Labels as defined in `01-market-overview.md`. Versions, licences and prices come from `_research-notes/E-technology.md`, where every figure has its source. A short overview for non-engineers is in `SYSTEM-ARCHITECTURE.md`.

## 1. Starting position

- **No existing code.** The folder `E:\CHAMIL\PROJECTS\marketeka.com` was empty before this research, so nothing constrains the choice and nothing had to be preserved.
- **Team (owner's decision):** the code is written with Claude Code, directed and reviewed by the owner, who has production Laravel, React and MySQL experience. The stack below follows the owner's choices; where they differ from the first recommendation, the trade-off is stated.
- **Budget assumption [A]:** a start-up budget; running cost in the low hundreds of US dollars a month at launch.

If either assumption is wrong, section 3 must be re-read.

## 2. What the architecture must do

| Driver | Consequence |
|---|---|
| SEO is the main free acquisition channel | Server-rendered HTML for every public page |
| Phones on mobile data | Small pages, images sized for the screen, edge caching in Colombo |
| Categories and attributes change often | Data-driven forms and filters (`07`) |
| Search in three scripts plus romanised text | A search engine we can tune with our own dictionaries |
| A small team | One codebase, one deployment, managed database, few moving parts |
| Trust features | Fast rules at posting and in chat; an audit trail on every staff action |
| PDPA from 1 Jan 2027 [O] | Know where every copy of personal data lives; retention and deletion built in |
| Later: apps, partners, other markets | A versioned API and a market identifier from day one — and nothing more yet |

## 3. Technology comparison

### 3.1 Backend framework

| Criterion | Laravel 13 (PHP 8.3–8.5) | NestJS 12 (Node) |
|---|---|---|
| Support | Bug fixes to 30 Sep 2027, security to 17 Mar 2028 [V] | No formal published support policy [V] |
| Built in | Queues and Horizon, auth (Sanctum, Socialite, Fortify), localisation, Scout (search drivers), Reverb (WebSockets), scheduling, mail, notifications [V] | Assembled from modules |
| Admin panel | Filament v5, open source [V] | None first-party |
| Development speed for this product | High: most platform needs are first-party | Lower: more assembly and decisions |
| Performance | Enough: classifieds traffic is read-heavy and cached at the edge | Higher raw throughput per process; not our bottleneck |
| Fit with the team [A] | Existing skill | Would be new |

**Decision: Laravel 13.** Reason: it removes the most build work for a small team, and the product's bottlenecks (search, images, caching) sit outside the framework. NestJS would be chosen for a team already expert in it; nothing in the workload requires it.

### 3.2 Frontend

| Option | For | Against |
|---|---|---|
| **Laravel + Inertia 2 + React 19, with server-side rendering** | One application, one router, one auth system, one deployment. React skills carry to a later mobile app. SSR gives crawlable HTML | SSR needs a Node process beside PHP; the public pages and the app share a bundle unless split carefully |
| Next.js 16 front end over a Laravel API | Best-in-class SSR, static regeneration, image handling | Two applications to build, deploy and secure; auth and validation duplicated; every page needs an API. More work for the same pages |
| Nuxt 4 / Vue 3.5 over an API | As Next.js, with Vue | Same cost; no advantage for a React team |
| Laravel Blade + Livewire | Simplest SSR; least JavaScript | Weaker for a rich chat, generated forms and a later React Native app |

**Decision (owner, 25 Nov 2026): Next.js 16 + React 19 + TypeScript + Tailwind CSS 4 for the public site, over the Laravel API.** The first recommendation was Inertia, for one deployment. The owner chose Next.js; it gives the strongest server rendering and image handling, and forces the API to exist from day one, which the mobile apps need anyway.

What this choice costs, and how it is contained [R]:

1. **Two applications** (Next.js and Laravel) in one repository, deployed by one pipeline.
2. **One source of rules.** Validation, permissions and business rules live only in Laravel. The Next.js site never re-implements them; it shows the API's errors.
3. **One contract.** The API is described in OpenAPI, TypeScript types are generated from it, and contract tests fail the build when the two sides disagree.
4. **Sign-in** uses Laravel Sanctum cookie sessions, with the API on a subdomain of the same site (section 11), so no token is kept in the browser's storage.
5. Guest pages are server components with little client JavaScript and are cached at the CDN edge (section 6); the budget in `08` §8 still applies.

### 3.3 Database

| Criterion | PostgreSQL 18 | MySQL 8.4 / 9.7 LTS |
|---|---|---|
| Managed price (DigitalOcean) | Identical [V] | Identical [V] |
| Dynamic attributes | JSONB with GIN indexes | JSON with generated-column indexes [not re-verified] |
| Text search | Full-text with a **Tamil** stemmer, plus `pg_trgm` similarity [V] | FULLTEXT; Sinhala/Tamil behaviour not verified |
| Vectors | `pgvector` 0.8.7, HNSW [V] | Native support not verified |
| Geography | PostGIS available | Built-in spatial types |
| Team experience [A] | Some | Strong |

**Decision (owner, 25 Nov 2026): MySQL 8.4 LTS, managed.** The first recommendation was PostgreSQL, for its text and vector features; it was a preference, not a necessity. MySQL matches the owner's experience and costs the same [V]. What changes:

- Ad attributes are a `JSON` column; the few attributes the back office filters on get indexed generated columns. Public filtering is done by the search engine either way.
- There is no trigram similarity and no Tamil stemmer, so **all text matching is the search engine's job**. If the search engine is down, people can still browse and filter; keyword search is limited.
- Duplicate checks use image fingerprints and a hash of the normalised title, not text similarity.
- MySQL has no partial indexes; composite indexes lead with `status` instead.
- Vector search (a Future feature) would use the search engine or a separate store; MySQL's own vector support was not verified [NV].

### 3.4 Search engine

No engine has a Sinhala stemmer; only PostgreSQL has a Tamil one [V]. Language handling is therefore our own normalisation and dictionaries in any engine, and the choice rests on typo tolerance, facets, operations and licence.

| Criterion | Meilisearch (CE) | Typesense | OpenSearch | Elasticsearch | PostgreSQL FTS + pg_trgm |
|---|---|---|---|---|---|
| Licence | MIT; sharding only in the BUSL enterprise edition [V] | Server GPL-3.0, clients Apache [V] | Apache 2.0, Linux Foundation [V] | AGPLv3 / SSPL / ELv2 [V] | PostgreSQL licence |
| Typo tolerance | Built in | Built in | Opt-in per query | Opt-in per query | Trigram similarity only |
| Facets with counts | Yes | Yes | Most flexible | Most flexible | Hand-built |
| Geo radius | Yes | Yes | Yes | Yes | PostGIS |
| Synonyms | Yes | Yes | Yes | Yes | Thesaurus |
| Operations | One binary | One binary, data in RAM (2–3× searchable data [V]) | JVM cluster | JVM cluster | None extra |
| Laravel Scout driver | First-party | First-party | Community | Community | Database driver |
| Managed price | From $14.88 a month [V] | Official prices not verified | DigitalOcean from $19.60 a month [V] | Not verified | — |
| Scale ceiling | Single node unless enterprise | RAM-bound | Very high | Very high | Shares the main database |

**Decision: Meilisearch Community Edition, self-hosted, behind Laravel Scout, with MySQL as the source of truth.** Reasons: typo tolerance and facets out of the box, the lightest operations, MIT licence, first-party Scout driver.

Conditions [R]:

1. **Phase 0 spike before committing:** load about 5,000 realistic ads in Sinhala, Tamil, English and romanised text into Meilisearch and Typesense; test typo tolerance on Sinhala and Tamil combining characters (unverified for every engine [NV]), romanised matching, facet speed. Choose on results.
2. All search calls go through one internal `ListingSearch` interface, so the engine can be replaced.
3. The index can be rebuilt from MySQL at any time with one command; search is never the only copy of anything.
4. **Review point at about 5 million live ads** or when a single node's memory is insufficient: move to OpenSearch (Apache 2.0) or Typesense in a cluster. Our target of 1 million live ads fits one node; Typesense's published sizing gives 2–3 GB of RAM for 1 million documents of 1 KB searchable text [V rule, A arithmetic].

### 3.5 Cache and queues

**Redis-compatible store (managed Valkey)** for cache, sessions, rate limits, queues (with Horizon) and WebSocket fan-out. One service, well understood. Managed 1 GB is $15 a month [V].

### 3.6 Summary of the stack

| Layer | Choice |
|---|---|
| Language / framework | PHP 8.4, Laravel 13 |
| Public web | Next.js 16, React 19, TypeScript, Tailwind CSS 4, server-rendered, calling the Laravel API |
| Back office | Laravel + Inertia 3 + React (section 14) |
| Database | MySQL 8.4 LTS (managed) |
| Search | Meilisearch CE via Scout |
| Cache / queue / sessions | Valkey (Redis-compatible), Horizon |
| Real-time | Laravel Reverb (WebSockets) |
| Object storage | Cloudflare R2 |
| Images | imgproxy behind Cloudflare |
| Edge | Cloudflare (CDN, WAF, Turnstile) |
| Hosting | DigitalOcean, Singapore or Bangalore — decided by a latency test |
| Mobile | PWA at launch; Expo / React Native in R3 |
| Monitoring | Sentry, Grafana Cloud, Laravel Pulse |

## 4. System context

```mermaid
flowchart LR
    U[Buyers and sellers<br/>phone or desktop browser, PWA] --> CF[Cloudflare<br/>CDN · WAF · Turnstile]
    APP_M[Mobile apps<br/>R3] --> CF
    ST[Staff] --> CF
    CF --> K[Marketeka application]
    K --> SMS[Local SMS gateway]
    K --> WA[WhatsApp Business Platform]
    K --> MAIL[Email service]
    K --> PG[Payment gateway<br/>R2]
    K --> AI[AI vendors<br/>R3]
    K --> PUSH[Web push services]
    CR[Search engine crawlers] --> CF
```

## 5. Backend: a modular monolith

Microservices are not justified: one small team, one product, no component with a scaling profile the monolith cannot serve. The cost of microservices (network failures between parts, distributed data, several deployments) would be paid with no benefit. The modular monolith keeps the option open.

### 5.1 Modules

```mermaid
flowchart TB
    subgraph App[One Laravel application]
        ID[Identity<br/>accounts · OTP · sessions · consent]
        CAT[Catalogue<br/>categories · attributes · locations]
        LST[Listings<br/>ads · media · lifecycle]
        SRCH[Search<br/>indexing · queries · saved searches]
        MSG[Messaging<br/>chat · contact reveals]
        TRUST[Trust<br/>risk rules · moderation · reports · reviews]
        BIZ[Business<br/>shops · teams · leads · analytics]
        BILL[Billing<br/>products · orders · payments · invoices]
        NOTIF[Notifications<br/>channels · preferences]
        AIM[AI<br/>gateway · jobs · results]
        ADMIN[Back office]
        SHARED[Shared kernel<br/>audit · i18n · money · events]
    end
    LST --> CAT
    LST --> ID
    SRCH --> LST
    MSG --> LST
    MSG --> ID
    TRUST --> LST
    TRUST --> MSG
    BIZ --> LST
    BILL --> LST
    BILL --> BIZ
    AIM --> LST
    ADMIN --> TRUST
    ADMIN --> CAT
    NOTIF --> ID
```

### 5.2 Rules that keep it modular

1. Each module lives in its own directory (`app/Modules/Listings/…`) with its models, actions, events, policies, routes and tests.
2. A module exposes a small public interface (action classes and events). Other modules do not query its tables directly.
3. Modules talk forwards by calling interfaces and backwards by **domain events** (`ListingApproved`, `MessageSent`, `PaymentSucceeded`). Search indexing, notifications and analytics all listen to events.
4. An automated architecture test fails the build if a module imports another module's internals.
5. One database, but each table has one owning module. This makes a later extraction a move, not a rewrite.

Candidates for extraction, only if measurements demand it: search indexing workers, image processing, chat fan-out.

## 6. Request flow and caching

```mermaid
flowchart LR
    B[Browser] --> E[Cloudflare edge, Colombo PoP]
    E -- cached HTML for guests --> B
    E -- miss or signed-in --> LB[Load balancer]
    LB --> W1[App server 1<br/>Next.js + Laravel API]
    LB --> W2[App server 2<br/>Next.js + Laravel API]
    W1 --> R[(Valkey<br/>cache · sessions · limits)]
    W1 --> P[(MySQL)]
    W1 --> M[(Meilisearch)]
    E --> IMG[imgproxy] --> O[(R2 object storage)]
```

| Cache | What | Lifetime | Invalidation |
|---|---|---|---|
| Edge HTML (guests only) | Home, results, ad pages | 60 s for results, 5 min for ad pages, with stale-while-revalidate | Ad pages purged on edit, sold, removal |
| Edge images | Every resized image | A year (URL contains the version) | New URL on change |
| Application cache | Category tree, attribute definitions, locations, safety notices, price list | Until changed | Tagged flush on admin save |
| Query cache | Counts per category and place for navigation | 5 min | Time only |
| Search engine | Listing index | — | Event-driven; full rebuild command |

Cloudflare has had a Colombo data centre since 2017 [V]. Whether other CDNs have one was not verified.

Signed-in responses are never cached at the edge. Guest pages contain no personal data.

**As built (K-3-18, 1 Dec 2026):**
- The website marks pages for the edge with `CDN-Cache-Control`, through `headers()` in `next.config.ts` (`src/lib/edge/policy.ts`).
  - Home and results: `public, max-age=60, stale-while-revalidate=60`. Ad pages: `max-age=300`.
  - A member's own pages: `no-store`.
  - Never on an RSC request (`rsc` header or `_rsc` parameter).
- Public pages hold nothing about the visitor: the owner's strip and the bell are fetched in the browser. So the edge keeps one copy per address without looking at cookies.
- When an ad changes, Listings' `ForgetAdPages` calls `App\Shared\Web\WebsiteCache`:
  1. every website server's `POST /hooks/cache` (HMAC-signed) forgets the ad's cached data and status;
  2. then Cloudflare purges the ad's three pages by URL.
- **Cloudflare configuration it needs** (to set up with hosting, K-1-03) [NV]:
  1. A Cache Rule for the website's host, excluding `/_next/` and `/hooks/`: "Eligible for cache", with the edge TTL taken from the origin's headers (Cloudflare reads `CDN-Cache-Control` before `Cache-Control`). The browser TTL also comes from the origin, so browsers keep obeying Next.js's `no-store`.
  2. A rule placed after it: bypass the cache when the request has an `rsc` header. This is a second guard behind the website's own rule.
  3. Keep the query string in the cache key (the default): results pages differ by their query, and RSC answers by `_rsc`.
  4. An API token with only "Zone · Cache Purge" for the zone, in the API's `CLOUDFLARE_API_TOKEN`.

**As built (K-2-02).** The application cache restores only the classes listed in `config/cache.php` `serializable_classes` (against object injection through a poisoned cache): the catalogue's models and form objects. Anything else cached must be plain data, or be added to that list.

**As built (K-1-10, 27 Nov 2026).** The website uses Next.js Cache Components:
- Each page has a static shell, prerendered once per language: the top bar, the bottom bar, and the site notice.
- The notice comes from `GET /api/v1/meta`, fetched without cookies in a `'use cache'` function. It is refreshed after a minute.
- Only the parts that depend on the visitor (for now, the account details) read the session cookie. They render inside `<Suspense>` and are never cached.
- The website calls the API in three ways (`apps/web/src/lib/api`):
  - `publicApi`: data that is the same for everyone. No cookies, so it can be cached.
  - `serverApi`: one visitor's data, forwarding their cookies.
  - `browserApi`: calls from the browser, with the CSRF token.
- Open item: the website server forwards `X-Forwarded-For`. The API must trust that header only from its own proxies (TrustProxies, configured with the hosting, K-1-04). Until then, server-side calls from the website count against one address's limits.

## 7. Search architecture

```mermaid
flowchart LR
    A[Ad approved / edited / sold / expired] -->|domain event| Q[Queue]
    Q --> IX[Indexer<br/>normalise · romanise · flatten attributes]
    IX --> MS[(Meilisearch<br/>one index per market)]
    U[User query] --> QP[Query pipeline<br/>normalise · detect script · synonyms · category hint]
    QP --> MS
    MS --> RES[Hits + facet counts]
    A --> SS[Saved-search matcher] --> N[Notifications]
```

**Index document (per ad):** id, market, title, description, **romanised key**, category path, ad type, price, condition, seller kind, verification flags, province / district / city ids and names in three languages, `_geo`, flattened attributes (`attr.fuel = hybrid`), boost flags, published time, quality score.

**Language handling (our own code):**

1. Unicode NFC; one policy for the zero-width joiner; strip invisible characters.
2. Script detection (Sinhala, Tamil, Latin) per query.
3. A romanised key generated for Sinhala and Tamil titles, normalised (v/w, th/t, aa/a) so "wahana", "vahana" and "වාහන" meet.
4. A staff-managed synonym dictionary: brands, models, categories and places across three scripts and common romanised spellings.
5. Category hinting: "axio" implies Vehicles › Cars › Toyota; used to rank and to pre-select filters.

**Ranking:** text relevance, then freshness, then quality score (photos, completeness, seller response rate). Paid placements are fetched separately into labelled slots (BR8), never by distorting organic ranking.

**Saved searches:** stored as structured queries. When an ad is approved, a job tests it against saved searches for its category and place and queues at most one digest per search per day.

**As built (K-4-12):** a saved search keeps the results page's parameters, and the daily digest runs each one through the same search as the page (`SearchAddress`, then `ListingSearch`), for the ads on the site since its last digest. Matching at digest time rather than at approval keeps one way of reading words and filters, so an alert finds exactly what the page would [A]. One digest per search per day; the member hears in the notification centre ("Search alerts") and by email.

**Fallback:** if Meilisearch is down, browsing by category, place and the main filters continues from MySQL, keyword search is reduced to a basic full-text match on titles, and a banner says search is limited.

**As built (K-3-13, 1 Dec 2026):** the fallback above, at the engine's level. `FallbackEngine` wraps the engine for the searches buyers wait on: results pages and similar ads. When the engine fails, or for 30 seconds after it failed, the same engine query is answered from MySQL through Listings' `BrowsableAds`. So browsing, filters, counts and orders work unchanged, and the answer says `limited`. Words match titles through the ngram full-text index. Search switched off browses the database too. The sitemap's counts do not fall back (they answer 503).

**As built (K-3-01 to K-3-03, 28 Nov 2026):**
- **No Laravel Scout.**
  - Scout's searchable models would put Search's code on Listings' `Listing` model, against the module rules (§5).
  - Scout's import writes into the live index, so the atomic swap would need our own code anyway.
  - The Search module therefore talks to Meilisearch through Laravel's HTTP client, behind its own engine interface (`Search\Engine\SearchEngine`). Its drivers are `meilisearch`, `array` (tests) and `null` (off). No Composer package was added [A].
  - Callers use `Search\Contracts\ListingSearch` (condition 2 of §3.4).
- **Indexing.**
  - Search reads ads through Listings' `SearchableAds` contract: live, not held, not deleted, and never a private field.
  - It listens to `ListingStatusChanged`, `ListingDeleted`, `ListingUpdated` (a price or contact change shown at once) and `SellerAdsHeld`.
  - Changed ads wait in `search_index_queue`, and a queued job writes them. Every write waits until Meilisearch has applied its task, so a row goes only once its change is in the index.
- **Lag.** The lag is the age of the oldest waiting change. `search:sync` (every minute) applies what failed and logs a critical alert past `search.lag.alert_seconds` (300 s) or when the engine is down. `search:status` shows it.
- **Rebuild** (condition 3), with `search:rebuild`:
  1. Fill `listings_lk__<time>`.
  2. Check that it holds every ad sent.
  3. Swap it with `listings_lk` in one Meilisearch task, then delete the old contents.

  While it runs, changes wait and are applied after the swap.
- **Language handling.**
  - Steps 1 and 2 are the shared `Text::normalize` and `Text::script` (K-1-08).
  - Step 3 is `Search\Actions\SearchKey`, the spike's tables ported to PHP, which gives the same output on 20 sample strings. Step 3 is applied to the indexed text and to the query.
  - Step 4 (K-3-04): the dictionary is Catalogue's `search_synonyms`, edited in the back office. Search gives it to Meilisearch as its `synonyms` setting, each word in its key, at every rebuild and within a minute of a change. Its first lists close the gaps the key leaves: "van" and වෑන් ("van", "vaen"), Tamil ஃபோன் and "phone" ("pon", "fone"), plurals ("car", "cars", கார்கள்).
  - Place spellings are the places' own aliases, indexed with each ad, rather than dictionary groups.
  - Step 5 (category hinting, K-3-09): the catalogue's match for the words is offered as a link to its category with its filters chosen ("Toyota Axio in Cars"), with a count. It does not change the ranking [A].
  - The relevance test set (K-3-05, 243 queries) measures the whole pipeline against Meilisearch: 100% found, 98% precision on generated ads [O].
- **Settings.**
  - Searchable: the title, then the labels, then the text.
  - Filterable: the fixed facets, price, time, `_geo`, and `attr`, which makes every `attr.<field>` filterable without listing the catalogue's fields. Tested on 1.58.
  - Sortable: price, time, distance.
  - Typos: from 4 and 8 letters.
- **Facets (K-3-06, 29 Nov 2026).**
  - What is counted comes from the chosen category's form: its filterable select, multi-select and yes/no fields, a dependent field once its parent is chosen, plus the kind of ad, the seller kind and the categories.
  - A filter with chosen values is counted without its own condition, in a query of its own. All the queries of one search go to Meilisearch in one `multi-search` request.
  - `GET /api/v1/search` returns the filters ready to draw, with labels and counts. The website draws them as links and GET forms, so every filtered state has an address.
  - Tested against Meilisearch 1.58 [V].
- **Places (K-3-07, 30 Nov 2026).** One `place` slug names a province, district or town. Ads are counted one level below it (districts, then towns) on `district_id` and `city_id`. Place pages are `/{lang}/ads/{location}` and `/{lang}/ads/{location}/{category}`, drawn by the same component as `/ads`.
- **Ranking and sorting (K-3-08, 30 Nov 2026).** The index ranks by Meilisearch's text rules, then the Colombo day of publication (`fresh_day`), then the ad's quality score (photos, filled fields, description, price; `config/listings.php`), then the exact time. A chosen order (newest, price) sits right after `words`, so it never puts a weaker match first. Days rather than seconds, so that quality decides within a day [A].
- **Results (K-3-10, 30 Nov 2026).** The index finds and orders the ads. Their cards come from Listings (`AdCards`, three indexed queries) rather than from the index documents [A]: photo links are signed when asked, the facts use the ad page's wording, and an ad that has just left the site is never shown. A search that finds nothing tries a spelling correction from the catalogue's and the dictionary's words (`Spelling`), then lists what to leave out with counts.
- **Suggestions (K-3-09, 30 Nov 2026).** `GET /search/suggest` gives the catalogue's matches, then popular searches from `search_query_counts`: daily counts per search key with nothing about who searched, personal-looking words never stored, kept 13 months.
- **Similar ads (K-3-12, 30 Nov 2026).** Five filtered queries in one `multi-search` request: the same item nearby, the same item, the same brand, a similar price, the same category. The item's fields come from the form's dependencies.
- **One market:** the indexer serves the default market's index. A second market needs its own index and routing by `market_id` [A].

## 8. Files, images and video

```mermaid
sequenceDiagram
    participant C as Phone
    participant A as App
    participant R as R2 (private bucket)
    participant J as Media job
    participant I as imgproxy + Cloudflare
    C->>C: resize to 2048 px, JPEG/WebP
    C->>A: ask for upload URL
    A-->>C: pre-signed URL (5 min, size and type limited)
    C->>R: upload
    C->>A: confirm
    A->>J: queue
    J->>R: read original
    J->>J: check real type · decode · strip metadata incl. GPS · re-encode · perceptual hash
    J->>R: write clean master
    I-->>C: resized, WebP/AVIF, cached at the edge
```

- **Storage:** Cloudflare R2 — $0.015 per GB-month, **no egress charge** [V]. Image-heavy classifieds make egress the long-term cost, which is why R2 is chosen.
- **Resizing:** self-hosted **imgproxy** behind Cloudflare for a flat cost. Cloudflare Images charges $0.50 per 1,000 unique transformations after 5,000 a month [V], which grows with the catalogue; it is the fallback if we want less to operate.
- **Safety:** uploads are decoded and re-encoded, which removes most malicious payloads and all metadata. Whether a given tool strips GPS by default was not verified [NV], so a test asserts a photo with GPS comes out without it. Signed imgproxy URLs prevent arbitrary resizing.
- **Documents** (verification, R2): private bucket, short-lived signed links, scanned with ClamAV (about 3 GB RAM for the daemon [V]), deleted after the decision per the retention schedule.
- **As built (K-2-03, 28 Nov 2026):**
  - The steps of the diagram, with the API's own server in place of R2 until hosting is chosen (`MEDIA_DISK=media`).
    - The upload URL is a signed route of the API that takes one file of the declared type and size.
    - Photos are served by another signed route, for an hour, with no session.
    - Both URLs are built on `APP_URL`, because the website's server may call the API at an internal address.
  - `MEDIA_DISK=r2` switches to pre-signed R2 URLs.
    - It needs `league/flysystem-aws-s3-v3` (not installed yet) and a bucket CORS rule allowing PUT from the website.
    - A pre-signed PUT cannot cap the file size [NV for R2], so the worker refuses oversized files there.
    - Not yet tried against R2 [NV].
  - The job decodes with PHP's GD, not libvips (no extension yet) [A].
  - Resizing at the edge (imgproxy) is not built: the website shows the 480 px thumbnail and links the 2048 px master.
  - **K-3-19 (1 Dec 2026):** a third size, 1280 px (`screen_key`), for the ad page, which offers it and the thumbnail in `srcset`. The 2048 px master (about 550 KB) was twice the page's image budget; the screen size is about 190 KB. Photos processed earlier fall back to the master.
  - Photos of ads the public may see (K-2-12) use a public route (`/api/v1/media/ads/{photo}/{variant}`), not a signed link: browsers may keep them for an hour, and the route stops answering as soon as the ad is removed. On R2 they are pre-signed for a day until imgproxy [A].
  - **D27 (11 Dec 2026): the Marketeka mark on ad photos.** As the worker processes a new upload it stamps the name (white with a soft shadow, `apps/api/resources/media/watermark.png`, drawn by `apps/web/scripts/make_watermark.py` in the heading font) over the centre of the 2048, 1280 and 800 px sizes, at 40% opacity and 45% of the photo's width (`config/media.php` `watermark`; `App\Shared\Media\Watermark`). The thumbnail stays clean [A]. The master is stamped too, because the public gets it (the Open Graph image, structured data, the sitemap), so no clean copy is kept; changing the mark later means asking for the photo again. The perceptual hash is taken before the mark, so a photo matches its unmarked copies. Only `ProcessPhoto` asks for the mark (`ImageRules::withWatermark()`): photos processed before 11 Dec 2026 stay as they are, and shop logos, verification papers and sizes remade by `listings:photo-sizes` are never stamped. `PHOTO_WATERMARK=false` turns it off for new uploads.
- **Maps (D28, 11 Dec 2026).** A category field of type `location` (the catalogue's `map_pin`, on property and land) holds the seller's point. The API never sends that point: `Listings\Actions\AdMapPoint` moves it to the nearest point of a grid (`config/listings.php` `map.grid`, 0.005°, about 550 m) and the ad's `map` carries that point and a circle (`map.radius_m`, 500 m) that covers the real place [A]. The website draws maps from standard 256 px map tiles with no map library and no key (`apps/web/src/lib/maps/tiles.ts`): the ad page's map is plain images and a circle drawn by the server, loaded lazily and held back by data saver; the posting form's picker moves the map under a fixed pin (drag, tap, arrow keys, or the phone's location: `Permissions-Policy` allows `geolocation` for the site itself only). "Open in Google Maps" is a Maps URL (no key). Tiles come from OpenStreetMap's servers, which ask for light use and their credit, until `MAP_TILES` (`NEXT_PUBLIC_MAP_TILES`, a build argument) names a tile service [A].
- **Video** (R3): short clips for vehicles and property through a managed video service. Not researched or priced in this pass [NV]; decide when the phase starts.

## 9. AI integration (R3)

```mermaid
flowchart LR
    F[Feature<br/>draft · pre-screen · translate] --> G[AI gateway<br/>one internal interface]
    G --> PII[Remove phone numbers,<br/>names, addresses]
    PII --> RT{Router<br/>cheap model first}
    RT --> V1[Vendor A]
    RT --> V2[Vendor B]
    RT --> ESC[Stronger model<br/>only if low confidence]
    V1 --> VAL[Validate against the<br/>category schema]
    V2 --> VAL
    ESC --> VAL
    VAL --> RES[(ai_results<br/>cost · model · outcome)]
    RES --> H[Human decides or edits]
```

Rules:

1. One interface, vendor-neutral. Vendors are chosen by the Phase 0 / Phase 7 language test, since quality in Sinhala and Tamil is unverified for every current model [NV].
2. AI output is a **suggestion** with a human step: the seller confirms a draft; a moderator decides a flagged ad.
3. Structured output is validated against the category's attribute schema; invalid output is discarded, never shown.
4. Calls run in queues with timeouts, a monthly budget cap and a kill switch (feature flag). If AI is off, every flow still works.
5. Personal data is removed before sending where possible; AI vendors are listed as processors (PDPA).
6. Every call is logged with model, tokens, cost and whether the human accepted the result — the data needed to judge value.
7. Cost expectation [A]: about $0.74 per 1,000 drafts and $0.51 per 1,000 pre-screens at the cheapest tier (notes E §6.2).

## 10. Payments (R2)

```mermaid
sequenceDiagram
    participant U as User
    participant A as App (Billing)
    participant G as Gateway (PayHere)
    U->>A: choose boost or plan
    A->>A: create order (pending) with idempotency key
    A-->>U: summary: price, dates, placement
    U->>G: pay on the gateway's hosted page
    G-->>A: server callback (signed)
    A->>A: verify signature and amount · mark paid once · write ledger · issue invoice
    A->>A: event PaymentSucceeded → activate boost / plan
    A-->>U: receipt and results page
    Note over A,G: A daily job reconciles orders against the gateway's records
```

- A `PaymentGateway` interface with one implementation per provider (PayHere first; a QR-capable gateway second).
- Card details never touch our servers (hosted checkout), which keeps PCI scope minimal.
- Orders, payments and ledger entries are append-only; corrections are new rows.
- Activation happens only on the verified server callback, never on the browser's return.
- No stored cards or automatic renewal until the gateway plan that allows it is taken (`06` §5).
- **Out of scope until the legal gate passes:** any flow that holds or forwards money between users.

## 11. Authentication and sessions

| Topic | Design |
|---|---|
| Members | Phone OTP (WhatsApp, then SMS), Google, email. Sanctum cookie sessions for the Next.js site, with the API on a subdomain of the same site (`HttpOnly`, `Secure`, `SameSite=Lax`, CSRF token); Sanctum tokens for the mobile apps. As built (K-1-12): email by a 6-digit code with the rules of phone codes; Google by OpenID Connect's code flow with PKCE, started and finished by the API in the website's session, behind the `google_sign_in` flag |
| OTP | 6 digits, 5-minute life, single use, stored hashed; 3 attempts per code; limits per number, IP and device; Turnstile before sending (free, unlimited [V]) |
| Staff | Separate guard and login URL; password plus TOTP; short sessions; optional IP allow-list |
| Sensitive actions | Re-verification by OTP before changing phone number, deleting the account or changing payout details (future) |
| As built (K-1-14) | Each session or token is a device in `member_sessions`. A revoked device is signed out at its next request. A new device is announced to the phone. A fresh code allows sensitive changes on that device for 10 minutes. |
| Passkeys | Later; Laravel's first-party package is pre-1.0 [V] |
| Authorisation | Policies per model; staff permissions as explicit grants; every check on the server |

## 12. Notifications

One `Notifier` service receives a typed notification and decides channels from the user's preferences and consent, quiet hours, and cost.

| Channel | Use | Notes |
|---|---|---|
| In-app | Everything | Stored; real-time over Reverb |
| Web push | Messages, alerts, ad status | Free; requires permission |
| Email | Alerts digest, receipts, account | Transactional provider to be chosen (not researched) |
| WhatsApp | OTP (MVP); utility templates (R2) | About USD 0.002 per message [O] |
| SMS | OTP fallback; critical account notices | Local gateway; LKR 0.60–1.10 [V]; 70 characters in Sinhala or Tamil |

Rules: transactional and marketing are separate classes; marketing needs consent read at send time; digests instead of bursts; every send is logged with its cost.

**As built (K-1-24, K-1-11, 27 Nov 2026).** The `Notifier` interface lives in the shared kernel, and the Notifications module implements it. Identity can then send a sign-in code at once, falling back from WhatsApp to SMS, without depending on Notifications, which listens to Identity. Channel drivers are `log` until a WhatsApp provider and a local SMS aggregator are contracted. `outbound_messages` keeps status and cost only, never the text.

**As built (K-2-22, 28 Nov 2026).** In-app notices are the Notifications module's notification centre (`notifications`), which listens to Listings and Trust. A notice goes to the centre always, by email when the member has a verified address, and by SMS for the critical account notices only (suspended, closed, active again). Web push came with K-4-13.

**As built (K-4-14, 6 Dec 2026).** The member chooses email and push for each kind of notice (ads, messages, search alerts) on `/{lang}/notifications/settings`. Every switch starts on, and only what the member changes is stored (`notification_preferences`). The centre always has every notice. Notices about the account always reach every channel the member has, and SMS stays for the critical ones. Quiet hours (22:00 to 07:00 market time, `messaging.push.quiet`, on unless turned off, `notification_settings`) send pushes silent rather than holding them [A]. Marketing stays consent, not a preference: four channels in the ledger, push included (`marketing_push`), read by the Notifier at send time. The digests are the ones already built: one unread-message notice per conversation, one search-alert digest per search per day.

**As built (K-4-13, 6 Dec 2026): web push.** A notice also goes by web push to each of the member's signed-in devices with alerts on (all but a report's acknowledgement), through the Notifier's new `push` channel. The API encrypts each message for its browser (RFC 8291) and signs the request with its VAPID key (RFC 8292), with PHP's OpenSSL and no new library. A subscription belongs to one sign-in (Identity's `SignedInDevices`): a signed-out device gets nothing more. Subscriptions the push service has dropped (404, 410), that fail 3 times in a row, or whose device is signed out are removed. Only the push services in `messaging.push.services` are called (12 §1.2). The website's service worker (`public/sw.js`) shows the notice and opens its page. Since K-4-23 it also keeps the offline page of each language, the home pages and the last 30 ad pages for use offline (network first), and the site's static files.

**As built (K-4-01, 3 Dec 2026): real time over Reverb.**

- Laravel Reverb is the WebSocket server; the website speaks its protocol with pusher-js, loaded only on the Messages pages.
- One private channel per member, `chat.{public id}`, joined through the API (`POST /api/v1/broadcasting/auth`, with the member session) and only by its owner. `GET /api/v1/me/chat/live` tells the website where to connect, or `null` while broadcasting is not `reverb`.
- An event says only what changed (`conversation.changed`: the conversation's id, and "message" or "read"), never the text. The page then asks the API, so the socket carries nothing that the API's own checks have not allowed.
- Events are sent after the database commits, through the queue. Reverb accepts connections from the website's host only and refuses client events.
- Without the socket, the pages fall back to asking on a timer while they are on the screen. They also catch up when the phone wakes the page and when the connection comes back (K-4-02).
- **On a weak signal (K-4-02):**
  - A message waits on the sender's screen until the API confirms it, and is tried again on its own.
  - Every try carries the same client key, so the API stores the message once.
  - When the recipient's app fetches a message, it is delivered, and the sender hears `delivered`.
- A message still unread after five minutes becomes a notice in the centre, and an email when the member has a verified address. The notice names the sender and the ad, never the text.

**As built (K-4-05, 3 Dec 2026): chat safety warnings.**

- The warnings, who sees each and their trigger words are data: the policy pack (`data/policy`), loaded into Catalogue's `chat_warnings` and read by Messaging through `ChatWarnings`. Changing a word is a change to the pack, not to code.
- **One matcher for members' words:** `App\Shared\I18n\Terms` finds the screening terms in an ad (K-2-17) and the trigger words in a message. English and romanised words are matched whole, with their plural or romanised endings; Sinhala and Tamil words from the start of a word, since both languages add endings.
- A message is read once, when it is stored, and keeps the keys of the warnings it set off. The API words them for each reader in their language when they read. The website only draws them: it never looks for words itself, so the app, the website and later the mobile apps warn alike.
- The precision test runs the pack's own phrases (`chat_test_phrases`) against the imported words, so a change of the words that breaks a phrase fails the build.

## 13. API

**As built (K-4-24): the apps.** The apps use the same `/api/v1` routes as the website, with a Sanctum token in place of the cookie (`Authorization: Bearer`, from `POST /auth/otp/verify` with `device_name` and `device_id`). A test walks a member's journeys that way. They register their devices for alerts with a Firebase token (`PUT /me/push/app`, behind the `app_push` flag); sending to them comes with the apps (K-8-01).

- **API first:** the Next.js site, and later the mobile apps, use one versioned REST API (`/api/v1`). The back office calls the same actions through Inertia. No separate business logic.
- JSON, cursor pagination, consistent error format, idempotency keys on writes, rate limits per token.
- OpenAPI description generated from code and tested.
- **Partner API** (dealer feeds, R3): scoped tokens per business, separate limits.
- Webhooks for partners only when a partner needs them.

## 14. Back office

**Laravel + Inertia + React** (owner's decision, 25 Nov 2026), served by the Laravel application on its own subdomain with a separate staff sign-in. Built on Inertia 3 (inertia-laravel 3.8, @inertiajs/react 3.11), the current major version when the work began on 27 Nov 2026 [V]; this blueprint first said Inertia 2.

As built (K-1-16 to K-1-18):
- staff sessions use their own store, table and cookies, so a member's session and a staff session never share a cookie, and script on the public site cannot read the staff CSRF token;
- the back office is in English, Sinhala and Tamil, like the rest of the product;
- the kit's data table keeps its state in the URL, and the module that owns the data applies it (`App\Shared\Table`).

The first recommendation was Filament, to save an estimated 4–6 weeks of screens [A]. The owner chose React, which keeps one UI technology across the product and lets the back office reuse the design system's components. To recover most of the lost time, the back office is built on a small kit made once — a data table with search, filters, sorting and paging; a form builder; a confirm dialog — and every list and edit screen uses it. The moderation queue is a purpose-built screen tuned for speed.

Inertia suits the back office well: it needs no SEO, it sits beside the models and policies it manages, and it avoids writing an API endpoint for every staff screen.

## 15. Logging, monitoring, backup and recovery

| Need | Tool | Cost |
|---|---|---|
| Errors | Sentry | Free developer tier; Team $29 a month [V] |
| Metrics, logs, uptime | Grafana Cloud free tier (10k series, 50 GB logs) [V] | $0 to start |
| Application insight | Laravel Pulse; Horizon dashboard | — |
| Alerts | Error rate, response time, queue lag, search index lag, OTP delivery failures, payment callback failures, disk and memory | — |
| Audit | Append-only `audit_logs` for staff and security events | — |

**As built (9 Dec 2026, K-1-05 software part).** An alert is a critical log line every time, and an email to `ALERT_EMAILS` at most once an hour per kind (`App\Shared\Monitoring\Alerts`). Raised today:
- a failed nightly backup, at once;
- from `monitor:check` every 15 minutes: no backup for 26 hours, or 10 or more failed background jobs in an hour;
- search index lag (`search:sync`) and one-time codes over the hourly threshold, which were log lines only before.

`/up` answers 500 when the database or the cache does not answer, so an uptime service calling it catches both. Error rate, response time, disk and memory belong to the tools in the table above, chosen with the hosting (K-1-03) [A].

**Backup and recovery**

| Asset | Protection |
|---|---|
| MySQL | Managed backups with point-in-time recovery — the provider's exact terms were not verified [NV]; **confirm in writing**. Plus our own nightly logical dump, encrypted, to a different provider's storage |
| Images | R2 with versioning; clean masters are the only copy that matters (originals are discarded after processing) |
| Search index | Rebuilt from MySQL |
| Configuration and secrets | In the deployment system and a secrets manager; never only on a server |
| Restore drill | Every quarter, into a clean environment, timed |
| Targets | Recovery point ≤ 24 h worst case (minutes with point-in-time recovery); recovery time ≤ 4 h |

## 16. Deployment, environments and scale

```mermaid
flowchart TB
    subgraph Edge
        CF[Cloudflare]
    end
    subgraph DO[DigitalOcean region]
        LB[Load balancer]
        A1[App 1: Next.js + PHP-FPM + Reverb]
        A2[App 2: Next.js + PHP-FPM]
        WK[Worker: queues · scheduler · imgproxy]
        SE[Search: Meilisearch]
        DB[(Managed MySQL)]
        VK[(Managed Valkey)]
    end
    R2[(Cloudflare R2)]
    CF --> LB --> A1 & A2
    A1 & A2 --> DB & VK & SE
    WK --> DB & VK & SE & R2
    CF --> WK
```

**Cost at launch [A, from verified unit prices in notes E §4]:** two 4 GB app servers ($48), managed MySQL 4 GB ($60.90), Valkey 1 GB ($15), search on a 4 GB server ($24), R2 for 100 GB (about $1.50), Cloudflare Free — about **$150 a month** before SMS, email, a load balancer and a worker server (whose prices were not verified). With headroom (three 8 GB app servers, 8 GB database, Cloudflare Pro): about **$450 a month** plus a database standby.

**Region.** Singapore or Bangalore. No rigorous latency measurement from Sri Lankan networks was found [NV]; a test from Dialog, SLT-Mobitel and Hutch connections in Phase 0 decides. With guest HTML cached at the Colombo edge, origin distance mostly affects signed-in and write requests. **Hosting outside Sri Lanka is a cross-border transfer under the PDPA** and needs the instrument or consent the Act requires [O] — a legal task, not an engineering one.

**Alternative start, assessed 11 Dec 2026:** Oracle Cloud's Always Free resources (one ARM server of 2 OCPU and 12 GB, a free managed MySQL of 50 GB), growing in steps without a rebuild. An option for the owner, not a decision: `HOSTING-ORACLE-CLOUD.md`.

**Environments:** local (Docker), staging (a small copy with anonymised data), production. Deployment by pipeline with zero-downtime releases and expand-then-contract database migrations.

**Scaling path**

| Stage | Signal | Action |
|---|---|---|
| 1 | Launch | The diagram above |
| 2 | App CPU over 60% at peak | Add app servers; they are stateless |
| 3 | Database read load | Read replica for search fallback, analytics and reports |
| 4 | Queue lag | Separate worker pools (media, indexing, notifications, AI) |
| 5 | Chat connections | Reverb on its own servers |
| 6 | `messages`, `events` tables large | Partition by month |
| 7 | Search memory | Bigger node, then a clustered engine (section 3.4) |
| 8 | A second country | A market row, its own search index, location tree, currency and gateway; same application |

## 17. International expansion: what is built now and what is not

Built from day one, because it is nearly free: a `markets` table; `market_id` on listings, locations and categories; currency codes with amounts; all text through translation files; time zones stored per market.

Not built until there is a second market: multi-region hosting, per-country domains, regional data residency, tax engines. Building them now would be cost without evidence.

## 18. Architecture risks

| Risk | Mitigation |
|---|---|
| Server-rendered pages too heavy | Budgets enforced in CI; server components; little client JavaScript on guest pages |
| Sinhala/Tamil search quality poor | Phase 0 spike; our own normalisation and dictionary; engine behind an interface |
| Meilisearch single-node ceiling | Rebuildable index; review point; OpenSearch path |
| Two applications drifting apart (Next.js site and Laravel API) | One repository and pipeline; generated types; contract tests |
| Provider lock-in | Standard components (MySQL, Redis protocol, S3 API, Docker) are portable |
| MySQL has no trigram similarity or Tamil stemmer | The search engine does text matching; fallback is browse and filter |

Product and business risks are in `16-risk-analysis.md`.
