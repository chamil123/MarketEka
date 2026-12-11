# E — Technology research notes (classified-ads marketplace, Sri Lanka)

Research date: **25 Nov 2026**. All prices USD unless stated, list prices, excluding tax.
Every fact carries its source URL; the access date for all of them is 25 Nov 2026 unless another date is given.

**How to read this file**

- **FACT** sections and tables contain only what a source said.
- **NOT VERIFIED** = I could not confirm it from an official page in this session (page did not render, third-party only, or no source found). Do not budget on these without checking.
- **ESTIMATE** = my arithmetic on top of verified unit prices, with the assumptions written out.
- **What the evidence favours** = interpretation, kept apart from the facts at the end of each topic.

---

## 1. Search engines

### 1.1 Facts

**Licences**

| Engine | Licence | Recent change | Source |
|---|---|---|---|
| Meilisearch | Community Edition MIT. Enterprise Edition is BUSL and "cannot be freely used in production"; the only EE-exclusive feature is sharding; EE is what runs Meilisearch Cloud | EE licence introduced (blog "Introducing the Meilisearch Enterprise Edition license") | https://www.meilisearch.com/docs/resources/self_hosting/enterprise_edition.md · https://www.meilisearch.com/blog/enterprise-license |
| Typesense | Server GPL-3.0; client libraries Apache | none found | https://github.com/typesense/typesense |
| OpenSearch | Apache 2.0, no CLA; moved by AWS to the Linux Foundation (OpenSearch Software Foundation) in Sept 2024 | governance change Sept 2024 | https://opensearch.org/about/ · https://www.devclass.com/development/2024/09/16/aws-hands-opensearch-to-linux-foundation-is-this-why-elasticsearch-was-made-open-source-again/1621865 |
| Elasticsearch | Triple-licensed: AGPLv3, SSPL 1.0 or Elastic License 2.0 (user's choice). AGPL option added Aug 2024 | 2021 Apache → SSPL/ELv2; Aug 2024 + AGPLv3 | https://www.elastic.co/blog/elasticsearch-is-open-source-again · https://www.infoq.com/news/2024/09/elastic-open-source-agpl |
| PostgreSQL FTS / pg_trgm | PostgreSQL Licence (part of core/contrib) | — | https://www.postgresql.org/docs/current/textsearch-dictionaries.html |

Versions seen: Meilisearch v1.56 (26 Oct 2026) — https://www.meilisearch.com/docs/changelog.md ; OpenSearch 3.6 (7 Apr 2026) per a third-party comparison, docs exist for 3.8 — https://tech-insider.org/elasticsearch-vs-opensearch-2026/ , https://docs.opensearch.org/3.8/analyzers/language-analyzers/index/ ; Elasticsearch 9.4.x per the same third-party page (**NOT VERIFIED** on elastic.co); PostgreSQL 18 (released 25 Sep 2025), latest minor 18.7 (12 Nov 2026), PG 19 at RC1 — https://www.postgresql.org/docs/release/18.7.0/ , https://www.postgresql.org/docs/19/release-19.html .

**Sinhala and Tamil — what actually exists**

| Engine | Sinhala | Tamil | Source |
|---|---|---|---|
| Meilisearch | Not in the list of languages with dedicated support. Docs: unlisted languages "still work"; whitespace-separated languages use the default (Latin) pipeline; docs recommend hybrid search with a multilingual embedder for better matching | Same — not listed | https://www.meilisearch.com/docs/resources/help/language.md |
| Typesense | Field-level `locale` (ISO 639-1) is passed to ICU for tokenisation; no locale = treated as English. Sinhala not named in the guide | Same; Tamil not named | https://typesense.org/docs/guide/locale.html |
| OpenSearch | No built-in `sinhala` analyzer. ICU plugin (`icu_analyzer`, ICU tokenizer) available for script-aware segmentation/normalisation | No built-in `tamil` analyzer (list has Bengali, Hindi, Thai … not Tamil) | https://docs.opensearch.org/latest/analyzers/language-analyzers/index/ · https://docs.opensearch.org/3.8/analyzers/tokenizers/icu-tokenizer/ |
| Elasticsearch | No Sinhala analyzer or stemmer; a forum thread lists si_LK among locales with no native analyzer | `stemmer` token filter list has Bengali and Hindi, **not** Tamil | https://www.elastic.co/docs/reference/text-analysis/analysis-stemmer-tokenfilter · https://discuss.elastic.co/t/guidance-on-language-analyzers-for-non-native-languages/384168 |
| PostgreSQL FTS | **No** Sinhala Snowball stemmer | **Yes** — `tamil` is in the Snowball language list (also `hindi`, `nepali`) | https://www.postgresql.org/docs/current/textsearch-dictionaries.html |

Summary of the fact: **no engine in this list ships a Sinhala stemmer; only PostgreSQL ships a Tamil stemmer.** All handle Sinhala/Tamil as Unicode, whitespace-tokenised text. Stop-word lists, synonym lists (e.g. Sinhala ↔ "Singlish" romanised ↔ English: "වාහන / wahana / vehicle") would be the project's own data in every engine. How well typo-tolerance behaves on Sinhala/Tamil combining characters: **NOT VERIFIED** for any engine — needs a hands-on test.

**Features**

| | Meilisearch | Typesense | OpenSearch / Elasticsearch | PostgreSQL FTS + pg_trgm |
|---|---|---|---|---|
| Typo tolerance | Built in (core feature) | Built in, on by default | Fuzzy queries (opt-in per query) | pg_trgm similarity; no typo tolerance in `tsvector` |
| Facets / filters | Yes; facet search returns ≤100 facet values; filterable value <468 bytes | Yes ("Faceting & Filtering") | Aggregations — the most flexible | GROUP BY / own counts; no facet engine |
| Geo-radius | Yes (**details of v1.56 not re-read — NOT VERIFIED here**) | Yes — sort by distance, radius or bounding box | Yes (`geo_distance`, geo shapes) | PostGIS |
| Synonyms | Yes | Yes | Yes (synonym filters) | Thesaurus dictionary |
| Vector / hybrid | Yes (hybrid since 2023; docs recommend it for unlisted languages) | Yes (vector NN search) | Yes (k-NN, hybrid) | pgvector extension |
| Limits / scale notes | 1,000 concurrent searches then 503; index recommended <2 TiB; 2³² docs per index; sharding only in EE (BUSL) | RAM = 2–3× size of *searched* fields; ≥2 vCPU; 4 vCPU ≈ 104 searches/s on 2.2M records | JVM cluster, shards/replicas, the heaviest to operate | Lives in the main DB; no extra service |
| Memory data points | **NOT VERIFIED** in this session | 1M HN titles = 165 MB; 2.2M recipes ≈ 900 MB; 28M books ≈ 14 GB; vectors 7 bytes × dims × records | **NOT VERIFIED** (no benchmark fetched) | — |

Sources: https://www.meilisearch.com/docs/learn/resources/known_limitations · https://github.com/typesense/typesense · https://typesense.org/docs/guide/system-requirements.html · https://www.meilisearch.com/docs/resources/help/language.md

**Managed-cloud prices**

| Service | Price | Source |
|---|---|---|
| Meilisearch Cloud (US-East prices; "prices vary by region") | XS 0.5 vCPU/1 GB $14.88 · S 1/2 GB $29.28 · M 2/4 GB $58.08 · L 2/8 GB $115.68 · XL 4/16 GB $259.36 per month; disk $0.165/GiB (32 GiB min → +$5.28); bandwidth $0.15/GB; fixed price regardless of search volume | https://www.meilisearch.com/pricing |
| Typesense Cloud | Hourly per RAM/vCPU config, bandwidth extra; Singapore and Mumbai regions listed; HA = 3–7 nodes. **Official figures did not render — NOT VERIFIED.** A competitor's article (Meilisearch, updated 25 Aug 2026) gives 0.5 GB ≈ $0.03/h (~$21.60/mo), 4 GB ≈ $115/mo, 8 GB ≈ $230/mo, HA triples nodes, bandwidth $0.09/GB after 10 GB | https://cloud.typesense.org/pricing · https://kubecon.meilisearch.com/blog/typesense-pricing |
| DigitalOcean Managed OpenSearch | 2 GB/1 vCPU $19.60 · 4 GB/2 $37.05 · 8 GB/4 $76.25 per month; storage $0.215/GiB | https://www.digitalocean.com/pricing/managed-databases |
| Amazon OpenSearch Service (Mumbai) | **NOT VERIFIED** — third-party only: t3.small.search ≈ $0.036/h, m7g.large.search ≈ $0.135/h, region not stated | https://coralogix.com/?p=68597 |
| Elastic Cloud | Hosted = resource-based, Serverless = usage-based; starting price **NOT VERIFIED** (page gave no figure) | https://www.elastic.co/pricing |

**Self-hosting cost at ~1M and ~10M documents — ESTIMATE**

Assumptions: ~1 KB of *searchable* text per listing (title, description, attributes in up to three languages); display-only fields excluded; Typesense's published rule "RAM = 2–3× searchable data" (https://typesense.org/docs/guide/system-requirements.html); DigitalOcean droplet prices (https://www.digitalocean.com/pricing/droplets): 4 GB $24, 8 GB $48, 16 GB $96, 32 GB general-purpose $252.

| Docs | Searchable data | RAM by Typesense rule | Single node (DO) | 3-node HA |
|---|---|---|---|---|
| 1M | ~1 GB | 2–3 GB | 4 GB droplet ≈ $24/mo | ≈ $72/mo |
| 10M | ~10 GB | 20–30 GB | 32 GB droplet ≈ $252/mo | ≈ $756/mo |

Meilisearch and OpenSearch at the same sizes: **NOT VERIFIED** — no vendor sizing rule was confirmed in this session; treat the table as an order of magnitude only. PostgreSQL FTS adds no node but shares the primary's RAM/IO.

### 1.2 What the evidence favours (interpretation)

- Language support does not separate the engines: none has Sinhala stemming, so the choice rests on typo tolerance, facets, operations and licence.
- For a small team starting small, Meilisearch (MIT, simplest ops, flat cloud price) or Typesense (GPL-3 server, in-RAM, published sizing) fit better than a JVM cluster. Meilisearch's horizontal sharding sits behind a BUSL licence — relevant only near the top of the growth range.
- GPL-3 on the Typesense *server* does not affect application code that talks to it over HTTP with the Apache clients; it would matter only if the server itself were modified and distributed. (Legal reading — confirm if it matters.)
- PostgreSQL FTS + pg_trgm is a workable day-one baseline (and the only one with Tamil stemming) but lacks typo tolerance and a facet engine.
- A Sinhala/Tamil/Singlish relevance test on real listing text is needed before committing; hybrid (keyword + multilingual embedding) is the vendor-suggested remedy for unlisted languages.

---

## 2. Frameworks

### 2.1 Facts — versions and support (as of 25 Nov 2026)

| Framework | Current stable | Support status | Source |
|---|---|---|---|
| Laravel | 13 (released 17 Mar 2026; 13.44.1 on 24 Nov 2026), PHP 8.3–8.5 | Bug fixes to 30 Sep 2027, security to 17 Mar 2028. Laravel 12: bug fixes ended 13 Aug 2026, security to 24 Feb 2027. Policy: 18 months bugs / 2 years security, yearly majors | https://endoflife.date/laravel · https://laravel.com/docs/master/releases |
| NestJS | 12 (v12.0.0 merged 14 Aug 2026; 12.5.0 on 12 Nov 2026); ESM core, Standard Schema validation | No formal published support policy; v11 active support ended 27 Aug 2026, security only | https://endoflife.date/nest · https://github.com/nestjs/nest/pull/16391 · https://infoq.com/news/2026/10/nestjs-12-observability |
| Next.js | 16 (22 Oct 2025; 16.4.6 on 9 Nov 2026) | 16: Maintenance LTS to 22 Oct 2027. 15: maintenance to 31 Jan 2027. **No v17 listed** on endoflife.date as of 22 Nov 2026 | https://endoflife.date/nextjs |
| Nuxt | 4 (16 Jul 2025; 4.7.0 on 23 Nov 2026) | Nuxt 3 maintenance ended 31 Jul 2026 | https://endoflife.date/nuxt |
| React | 19 (5 Dec 2024; 19.3.1 on 14 Oct 2026) | Only 19 in active support | https://endoflife.date/react |
| Vue | 3.5 (3.5.46 on 20 Nov 2026) | Only 3.5 supported; Vue 2 EOL 31 Dec 2023 | https://endoflife.date/vue |
| Filament (Laravel admin) | v5 (16 Jan 2026 — "no new features", enables Livewire 4); v5.7.6 / v4.12.6 in Aug 2026 | v4 bugs to 15 Jan 2027, security to 15 Jan 2028 | https://filamentphp.com/docs/introduction/version-support-policy · https://filamentphp.com/insights/alexandersix-major-performance-improvements-and-security-patches-for-filament-v4-12-and-v5-7 |
| Expo / React Native | Expo SDK 58 (15 Oct 2026), React Native 0.88; New Architecture only since after SDK 54 | — | https://expo.dev/changelog/sdk-58.md |
| Flutter | 3.47 (12 Aug 2026) confirmed; 3.50 scheduled for Nov 2026 — **shipped or not: NOT VERIFIED** | — | https://docs.flutter.dev/release/whats-new.md |

**What each offers (from official docs/product pages)**

| Need | Laravel 13 | NestJS 12 | Next.js 16 / Nuxt 4 |
|---|---|---|---|
| SSR / SEO | Blade server-rendered; Inertia 2 starter kits for React/Vue/Svelte; Livewire | API framework — pairs with a separate SSR front end | Purpose-built SSR/SSG/ISR front ends |
| Queues | First-party queues + Horizon (listed among Laravel packages) | Via modules (BullMQ etc. — **not re-verified here**) | None built in |
| Auth | Built-in auth in starter kits; Sanctum, Socialite, Fortify; first-party `laravel/passkeys` (v0.1.0, Apr 2026, pre-1.0) exposed through Fortify `Features::passkeys()`; WorkOS AuthKit variant | Passport/guards modules (**not re-verified**) | Third-party libraries |
| Admin panel | Filament v5 (open source), Nova (paid, first-party) | No first-party admin | None |
| i18n | Built-in localisation | Module | Framework i18n routing / modules |
| Real-time, search glue | Reverb, Echo, Scout (drivers for Meilisearch/Typesense etc.) | Gateways | — |

Sources: https://laravel.com/docs/master/releases (package list, starter kits) · https://laravel-news.com/laravel-introduces-first-party-passkey-authentication-support · https://packagist.org/packages/laravel/passkeys

**Developer availability in Sri Lanka:** **NOT VERIFIED.** No SLASSCOM or Stack Overflow country data found. Only unsourced blog claims exist (e.g. "Node.js with React is the most common full-stack configuration" — https://vertex-jobs.vercel.app/blog/top-10-in-demand-tech-skills-sri-lanka-2026 ), which should not be relied on.

**Mobile**

- React Native/Expo: shares React skills and TypeScript with a React web front end; SDK 58 current (source above).
- Flutter: single Dart codebase, own rendering; 3.47 confirmed (source above).
- PWA: no store presence or review; push/install behaviour on iOS vs Android — **NOT VERIFIED** in this session.

### 2.2 What the evidence favours (interpretation)

- For a small team, one framework that already contains queues, auth, admin (Filament), i18n and search integration (Scout) reduces the number of parts to build — that is Laravel's documented profile. NestJS gives the same pieces only by assembling modules, plus a separate SSR front end.
- SEO needs server-rendered HTML: Laravel + Blade/Inertia SSR, or a Next.js/Nuxt front end over an API. Both are current and supported into 2027–2028.
- The team's existing skills should weigh more than any market claim, since no Sri Lankan hiring data could be verified.
- Mobile: a responsive, fast web/PWA first, then Expo or Flutter by team skill; nothing in the evidence separates the two on support status.

---

## 3. Databases

### 3.1 Facts

| Topic | PostgreSQL | MySQL | Source |
|---|---|---|---|
| Current versions | 18 (25 Sep 2025; async I/O, B-tree skip scan, virtual generated columns); 18.7 on 12 Nov 2026 | LTS 9.7 (21 Apr 2026, premier support to Apr 2031); LTS 8.4 (to Apr 2029); innovation 26.10 | https://www.postgresql.org/about/press/presskit18 · https://endoflife.date/mysql |
| Full-text | `tsvector`/GIN, Snowball incl. Tamil, pg_trgm | FULLTEXT indexes (ngram parser) — **Sinhala/Tamil behaviour NOT VERIFIED** | https://www.postgresql.org/docs/current/textsearch-dictionaries.html |
| Vectors | pgvector 0.8.7: HNSW + IVFFlat; `vector` indexable to 2,000 dims, `halfvec` to 4,000; binary quantisation; iterative scans for filtered queries (0.8.0+) | Native vector support — **NOT VERIFIED** | https://github.com/pgvector/pgvector |
| Dynamic attributes | JSONB + GIN indexes vs EAV tables — comparison benchmarks **NOT VERIFIED** in this session | JSON type + generated-column / multi-valued indexes — **NOT VERIFIED** | — |
| Location | PostGIS extension — **not re-verified here** | Built-in spatial types — **not re-verified** | — |
| Partitioning / replication | Declarative partitioning, streaming + logical replication — **not re-verified here** | Partitioning, async/semi-sync/group replication — **not re-verified** | — |

**Managed pricing**

| Provider | Price | Source |
|---|---|---|
| DigitalOcean Managed PostgreSQL **and** MySQL (identical) | 1 GB/1 vCPU $15.15 · 2 GB $30.45 · 4 GB/2 vCPU $60.90 · 8 GB/4 $122.10 · 16 GB/6 $244.35 per month; extra storage $0.215/GiB; 0–2 additional nodes (per-node price not shown — **NOT VERIFIED**) | https://www.digitalocean.com/pricing/managed-databases |
| AWS RDS PostgreSQL db.t4g.medium, Mumbai | $0.084/h single-AZ (~$61/mo), $0.167/h Multi-AZ (~$122/mo) — **third-party figure, NOT VERIFIED on aws.amazon.com**; storage, backups extra | https://sparecores.com/database/aws/db.t4g.medium |
| Hetzner | No managed database offering seen on the cloud page — **NOT VERIFIED** either way | https://www.hetzner.com/cloud/ |

### 3.2 What the evidence favours (interpretation)

- Managed price is the same for both on DigitalOcean, so cost does not decide it.
- PostgreSQL covers more of this workload inside one database: JSONB attributes, PostGIS radius queries, Tamil FTS, pg_trgm and pgvector (verified above). That allows a later, not day-one, move to a dedicated search engine or vector store.
- A hybrid schema (fixed columns for common fields + JSONB for per-category attributes) is the usual alternative to EAV; I found no benchmark in this session, so treat it as a design preference, not a measured result.

---

## 4. Infrastructure and cost

### 4.1 Facts — unit prices

| Item | Price | Source |
|---|---|---|
| DigitalOcean Basic droplets | 2 GB/1 vCPU $12 · 2 GB/2 $18 · 4 GB/2 $24 · 8 GB/4 $48 · 16 GB/8 $96; transfer 2–6 TB included | https://www.digitalocean.com/pricing/droplets |
| DigitalOcean General Purpose | 8 GB/2 dedicated vCPU $63 · 16 GB/4 $126 · 32 GB/8 $252 | same |
| DigitalOcean Managed Valkey | 1 GB $15 · 2 GB $30 · 4 GB $60 | https://www.digitalocean.com/pricing/managed-databases |
| DigitalOcean Spaces | $5/mo incl. 250 GiB + 1 TiB egress; then $0.02/GiB storage, $0.01/GiB egress; built-in CDN | https://www.digitalocean.com/pricing/spaces-object-storage |
| DigitalOcean regions | Singapore / Bangalore availability — **not re-verified in this session** | — |
| Hetzner Cloud | Locations: Germany, Finland, **Singapore** (since 2024), USA. **No India location.** Singapore: CPX12 (1 vCPU/2 GB/40 GB) €15.99/mo; CCX13 (2 dedicated vCPU/8 GB/80 GB) €54.49/mo; included traffic 0.5–5 TB by plan; overage $8.49/TB. Prices rose for new orders from 15 Jun 2026. Other Singapore plan prices (CPX22 ≈ €26.49, CPX32 ≈ €48.99) are third-party — **NOT VERIFIED** | https://www.hetzner.com/cloud/ · https://www.hetzner.com/cloud-singapore/ · https://www.bitdoze.com/hetzner-cloud-cost-optimized-plans/ |
| AWS EC2 t4g.medium (2 vCPU/4 GB) | $0.0336/h on-demand (~$24.5/mo); page states it covers ap-south-1 and ap-southeast-1 — third-party tracker | https://instances.vantage.sh/aws/ec2/t4g.medium?region=ap-south-1 |
| AWS S3 / egress, Mumbai/Singapore | **NOT VERIFIED** (table did not render); first 100 GB/month egress free across AWS | https://aws.amazon.com/s3/pricing/ |
| AWS CloudFront flat-rate plans | Free $0 (1M requests, 100 GB) · Pro $15 (10M requests, 50 TB) · Business $200 (125M requests) · Premium $1,000; no overage charges; include WAF rules (5/25/50/75) | https://aws.amazon.com/cloudfront/pricing/ |
| Cloudflare R2 | $0.015/GB-month; Class A $4.50/M, Class B $0.36/M; **egress free**; free tier 10 GB + 1M A + 10M B | https://developers.cloudflare.com/r2/pricing/ |
| Cloudflare Images | Transformations: 5,000 unique/month free, then $0.50 per 1,000 unique; stored $5 per 100k; delivered $1 per 100k | https://developers.cloudflare.com/images/pricing/ |
| Cloudflare plans | Free $0 · Pro $20/mo (annual) or $25 · Business $200 (annual) or $250; free managed WAF ruleset on all | https://www.cloudflare.com/plans/network-cdn/ |
| Bunny CDN | Asia & Oceania $0.03/GB (standard network); volume network $0.005/GB (10 PoPs); $1 monthly minimum | https://bunny.net/pricing/ |
| Bunny Storage / Optimizer | $0.01/GB (1 region HDD), $0.02/GB (2 regions); Optimizer $9.50 per website/month | https://bunny.net/pricing/storage/ |

**Latency for Sri Lankan users**

- No current, rigorous Colombo → Singapore vs Mumbai measurement was found — **NOT VERIFIED**. Anecdotal only: one user report (2024, during a SEA-ME-WE 5 fault) of ~27 ms to Mumbai and ~60 ms to Singapore (https://reddit.rtrace.io/r/ValorantTechSupport/comments/1c9kazq/sri_lanka_valorant_high_ping_issue_only_thread); a hosting site quoting 60–90 ms to Singapore (https://lankawebsites.com/speed-test).
- Cloudflare has had a Colombo data centre since 2017 (https://blog.cloudflare.com/colombo/). Whether other CDNs have a Colombo PoP: **NOT VERIFIED**.
- No AWS region in Sri Lanka was found. Nearest: Mumbai (ap-south-1), Singapore (ap-southeast-1).

### 4.2 Cost scenarios — ESTIMATE

Built only from the unit prices above. Excludes tax, support plans, SMS/OTP, AI, domain, email, staging, and engineer time. "≈" items contain a NOT VERIFIED component.

| Component | A. DigitalOcean, lean | B. DigitalOcean, with headroom | C. Hetzner Singapore, self-managed | D. AWS Mumbai |
|---|---|---|---|---|
| App servers | 2 × 4 GB = $48 | 3 × 8 GB = $144 | 3 × CCX13 = €163.5 | 2 × t4g.medium ≈ $49 |
| Database | Managed PG 4 GB $60.90 | Managed PG 8 GB $122.10 + standby (price NOT VERIFIED) | Self-hosted PG on CCX13 €54.5 (+ your own backups/PITR) | RDS Multi-AZ ≈ $122 + storage (NOT VERIFIED) |
| Redis/Valkey | 1 GB $15 | 2 GB $30 | on an app node / CPX12 €16 | ElastiCache — NOT VERIFIED |
| Search node | Meilisearch on 4 GB droplet $24 | 8 GB droplet $48 | CCX13 €54.5 | OpenSearch Service — NOT VERIFIED |
| Object storage | R2: 100 GB ≈ $1.50, egress $0 | R2: 500 GB ≈ $7.50 | R2 same | S3 — NOT VERIFIED |
| CDN / WAF | Cloudflare Free $0 | Cloudflare Pro $25 | Cloudflare Free/Pro $0–25 | CloudFront Pro $15 |
| Image resizing | imgproxy on app nodes $0 | Cloudflare Images transformations, e.g. 100k unique/mo ≈ $47.50 | imgproxy $0 | imgproxy $0 |
| Errors/metrics | Sentry Developer + Grafana Cloud free $0 | Sentry Team $29 | $0–29 | $0–29 |
| **Verified subtotal / month** | **≈ $150** | **≈ $450 + DB standby** | **≈ €290–315** | **≈ $190 + four unverified AWS lines** (load balancer, NAT, egress, cache, search — plausibly several hundred dollars; do not budget from this row) |

### 4.3 What the evidence favours (interpretation)

- A start-up deployment with a managed database fits in roughly $150–500/month on DigitalOcean with Cloudflare in front; AWS could not be priced reliably here and is normally the dearest of the three for this shape.
- Hetzner Singapore is no longer the obvious bargain after the June 2026 increase and has small included traffic; without a managed database the team carries backups and failover itself.
- Image-heavy classifieds make egress the long-term cost driver: R2's free egress and Cloudflare's Colombo PoP are the two verified points that most directly address Sri Lankan delivery.
- Singapore vs Mumbai should be decided by a ping/traceroute test from Dialog, SLT-Mobitel and Hutch connections — the evidence found is anecdotal. With HTML cached at a Colombo edge, origin distance matters mainly for logged-in and write requests.

---

## 5. Image / video pipeline

### 5.1 Facts

| Option | Model / price | Source |
|---|---|---|
| imgproxy (self-hosted) | Open-source edition free (licence not stated on the pricing page — **NOT VERIFIED**); Pro $49/mo or $499/yr up to 16 workers (adds advanced compression, dynamic watermarks, video previews) | https://imgproxy.net/pricing/ |
| Thumbor (self-hosted) | Open source; latest release/status **NOT VERIFIED** in this session | — |
| Cloudflare Images | 5,000 unique transformations/month free, then $0.50 per 1,000; changing only format/quality is not a new transformation; works on images kept in R2 | https://developers.cloudflare.com/images/pricing/ |
| Cloudinary | Free 25 credits/mo; Plus $99/mo (225 credits); Advanced $249/mo (600 credits). 1 credit = 1,000 transformations **or** 1 GB storage **or** 1 GB image bandwidth | https://cloudinary.com/pricing |
| Bunny Optimizer | $9.50 per website/month flat, on top of CDN traffic | https://bunny.net/pricing/storage/ |
| ClamAV (malware scan) | Stable 1.5.4, LTS 1.4.6 (both 7 Aug 2026, per third-party guides — version **NOT VERIFIED** on clamav.net); official docs: minimum recommended RAM 3 GiB+ on Linux servers (signatures load into memory) | https://docs.clamav.net/print.html · https://www.clamav.net/download |
| EXIF/GPS stripping | Tool-specific defaults (imgproxy / libvips / Cloudflare metadata options): **NOT VERIFIED** in this session — must be tested, since a phone photo's GPS tag would reveal a seller's home | — |

### 5.2 What the evidence favours (interpretation)

- At 1M listings × ~5 photos × 3–4 sizes, per-transformation pricing (Cloudflare $0.50/1,000 unique, Cloudinary credits) grows with the catalogue; self-hosted imgproxy behind a CDN has a flat cost. Cloudflare Images is the low-effort start; imgproxy is the cost-stable end state.
- Strip metadata and re-encode on upload (not on delivery), keep originals private, and budget ~3 GB RAM for a ClamAV daemon.

---

## 6. AI services

### 6.1 Facts — LLM prices (per 1M tokens)

| Model | Input | Output | Notes | Source |
|---|---|---|---|---|
| Claude Haiku 5.5 | $0.10 | $0.50 | Prompts ≤100k tokens; batch $0.05 / $0.25 | https://platform.claude.com/docs/en/about-claude/pricing |
| Claude Sonnet 5.5 | $2 | $10 | Cache read $0.10; batch $1 / $5 | same |
| Claude Opus 5.5 | $4 | $20 | Batch $2 / $10 | same |
| Claude Haiku 4.5 | $1 | $5 | Older tokenizer | same |
| OpenAI gpt-6-luna | $0.10 | $0.50 | | https://developers.openai.com/api/docs/pricing |
| OpenAI gpt-5.4-mini | $0.75 | $4.50 | Batch half price | same |
| OpenAI gpt-6.2-sol | $2 | $10 | | same |
| Gemini 3.5 Flash-Lite | $0.30 | $2.50 | Same rate for text/image/audio input; batch −50% | https://aistudio.google.com/docs/pricing |
| Gemini 3.8 Flash | $0.75 → **$1.50 from 1 Jan 2027** | $3.75 → **$7.50** | | same |
| Gemini 3.1 Pro Preview | $2 | $12 | ≤200k prompt | same |

Claude specifics: Batch API = 50% off, stacks with prompt caching; Claude 4.7+ tokenizer yields ~30% more tokens than older models for the same text; image cost = ⌈w/28⌉ × ⌈h/28⌉ visual tokens — a 1000×1000 px image = 1,296 tokens; max 4,784 tokens/image on 4.7+ models. (https://platform.claude.com/docs/en/about-claude/pricing · https://platform.claude.com/docs/en/build-with-claude/vision)

**Sinhala / Tamil quality**

- SinhalaMMLU (EMNLP 2025, 7,000+ native Sinhala questions): Claude 3.5 Sonnet 67.65%, GPT-4o 62.95%, Claude 3 Haiku 42.14%, best open model (Qwen2.5-72B) 41.18%; most open models near chance (~22%); large drops on culturally grounded questions. https://arxiv.org/html/2509.03162v1
- That benchmark covers 2024-generation models. **Sinhala/Tamil quality of any model in the price table above is NOT VERIFIED** — no 2026 benchmark for current models was found. Tamil-specific benchmark: none found.
- A 2026 paper reports that safety mechanisms "do not consistently generalise" to Sinhala prompts (ChatGPT and Claude tested). https://orca.cardiff.ac.uk/id/eprint/190126/1/3776574.3831155.pdf

**Moderation, embeddings, speech, translation**

| Service | Price / support | Source |
|---|---|---|
| OpenAI `omni-moderation-latest` | Free; Sinhala/Tamil accuracy **NOT VERIFIED** | https://developers.openai.com/api/docs/pricing |
| Amazon Rekognition image moderation | $0.0010/image (first 1M/month), $0.0008 next 4M; 1,000 images/month free for 12 months (taken from the page's worked examples) | https://aws.amazon.com/rekognition/pricing/ |
| Google Vision SafeSearch | **NOT VERIFIED** (page did not render) | https://cloud.google.com/vision/pricing |
| Azure AI Content Safety | **NOT VERIFIED** (official page showed no figures) | https://azure.microsoft.com/pricing/details/content-safety/ |
| Embeddings | OpenAI text-embedding-3-small $0.02/M, -3-large $0.13/M; Gemini Embedding 2 $0.20/M text, $0.00012 per image; gemini-embedding-001 $0.15/M. Sinhala/Tamil retrieval quality **NOT VERIFIED** | OpenAI and Gemini pricing pages above |
| Vector store | pgvector 0.8.7 inside PostgreSQL (HNSW, ≤2,000 dims indexed, 4,000 with halfvec); dedicated vector DB pricing not researched | https://github.com/pgvector/pgvector |
| Speech-to-text | OpenAI: gpt-4o-mini-transcribe $0.003/min, gpt-transcribe $0.0045/min, Whisper $0.006/min (Sinhala/Tamil accuracy **NOT VERIFIED**). Google STT V2: `si-LK` listed for the Chirp model in asia-southeast1; price **NOT VERIFIED** (sources conflict: $0.016/min standard vs $0.003/min dynamic batch). Azure Speech: `si-LK` and `ta-IN` supported for real-time/fast/batch. A `ta-LK` (Sri Lankan Tamil) locale was not found on either — **NOT VERIFIED** | https://developers.openai.com/api/docs/pricing · https://cloud.google.com/speech-to-text/v2/docs/speech-to-text-supported-languages · https://learn.microsoft.com/azure/ai-services/speech-service/language-support?tabs=stt |
| Google Cloud Translation | NMT $20 per 1M characters after 500k free/month; Translation LLM $10 per 1M input + $10 per 1M output characters (from search snippets of the official page — treat as **partly verified**). Sinhala: NMT only. Tamil: NMT and Translation LLM | https://cloud.google.com/translate/pricing · https://docs.cloud.google.com/translate/docs/languages |
| Azure Translator | Free tier 2M characters/month; paid S1 rate **NOT VERIFIED** (showed "$-"); Sinhala/Tamil support **NOT VERIFIED** | https://azure.microsoft.com/en-us/pricing/details/translator/ |

### 6.2 Cost per 1,000 listings — ESTIMATE

Assumptions (change these and the numbers move proportionally):

- 3 photos per listing, each downscaled to ~1000×1000 px = 1,296 visual tokens (Claude's formula). **Other vendors count image tokens differently — their rows assume the same token count and are approximate.**
- (a) Suggestion: 3,900 image tokens + 1,500 prompt tokens (instructions + category list) = 5,400 input; 400 output (title, description in one language, category, attributes as JSON). Per 1,000 listings: 5.4M input, 0.4M output.
- (b) Moderation: 3,900 image tokens + 700 text tokens (listing + policy prompt) = 4,600 input; 100 output. Per 1,000: 4.6M input, 0.1M output.
- Not included: thinking tokens (billed as output on models that think by default), retries, descriptions in three languages (roughly triples the output), the fact that Sinhala/Tamil text uses more tokens per word than English (size **NOT VERIFIED**).

| Model | (a) Title/description/category from photos | (b) Text + image moderation | With batch (−50%) where offered |
|---|---|---|---|
| Claude Haiku 5.5 | $0.74 | $0.51 | $0.37 / $0.26 |
| Claude Sonnet 5.5 | $14.80 | $10.20 | $7.40 / $5.10 |
| Claude Opus 5.5 | $29.60 | $20.40 | $14.80 / $10.20 |
| OpenAI gpt-6-luna | ≈ $0.74 | ≈ $0.51 | — |
| OpenAI gpt-5.4-mini | ≈ $5.85 | ≈ $3.90 | ≈ $2.93 / $1.95 |
| Gemini 3.5 Flash-Lite | ≈ $2.62 | ≈ $1.63 | ≈ $1.31 / $0.82 |
| Gemini 3.8 Flash (2026 price) | ≈ $5.55 | ≈ $3.83 | doubles from 1 Jan 2027 |
| Rekognition (images only, 3 per listing) | — | $3.00 | — |
| OpenAI omni-moderation | — | $0 | — |

Arithmetic example, Haiku 5.5 (a): 5.4 × $0.10 + 0.4 × $0.50 = $0.54 + $0.20 = $0.74.

### 6.3 What the evidence favours (interpretation)

- At the cheapest tier (Haiku 5.5, gpt-6-luna) both AI features cost under about $1.50 per 1,000 listings combined — small beside hosting; at mid-tier models it is $10–25 per 1,000. Cost is therefore not the constraint; **Sinhala/Tamil quality is, and it is unverified for every current model.**
- A two-tier design fits the prices: a cheap model on every listing, a stronger model only on flagged or low-confidence ones; batch mode for moderation that can wait.
- Before choosing, run a small blind test (a few hundred real Sinhala, Tamil and Singlish listings) across two or three vendors for suggestion quality and moderation accuracy. Keep human review for flagged items — the one safety study found says safeguards weaken in Sinhala.
- Start embeddings in pgvector; a dedicated vector store is only justified by measured need.
- Translation: Google NMT covers both languages at a known price; LLM translation may read more naturally but is unverified for Sinhala (Google's own Translation LLM does not list Sinhala).

---

## 7. Auth and security building blocks

### 7.1 Facts

| Building block | Fact | Source |
|---|---|---|
| Passkeys / WebAuthn | Laravel has a first-party `laravel/passkeys` package (v0.1.0, Apr 2026, still pre-1.0), enabled through Fortify `Features::passkeys()`; WorkOS AuthKit starter-kit variant offers passkeys, free up to 1M MAU. "Default in starter kits" claim: **NOT VERIFIED** | https://laravel-news.com/laravel-introduces-first-party-passkey-authentication-support · https://packagist.org/packages/laravel/passkeys · https://laravel.com/docs/master/releases |
| Cloudflare Turnstile | Free: unlimited challenges, up to 20 widgets, 10 hostnames per widget. Enterprise: contact sales | https://developers.cloudflare.com/turnstile/plans/ |
| hCaptcha | Basic free (no stated limit); Pro $139/mo (or $99/mo yearly) incl. 100k evaluations, then $0.99 per 1,000 | https://www.hcaptcha.com/pricing |
| WAF | Cloudflare: free managed ruleset on all plans; Pro $20–25/mo, Business $200–250/mo; custom-rule limits 70 / 225 / 450; rate-limiting rule counts per plan **NOT VERIFIED**. AWS CloudFront flat-rate plans bundle WAF rules (5 / 25 / 50) | https://www.cloudflare.com/plans/network-cdn/ · https://aws.amazon.com/cloudfront/pricing/ |
| OTP rate-limiting patterns | No authoritative source fetched in this session (e.g. OWASP guidance) — **NOT VERIFIED**. SMS OTP cost and SMS-pumping fraud exposure for Sri Lankan numbers: not researched | — |

### 7.2 What the evidence favours (interpretation)

- Turnstile (free, unlimited) in front of sign-up, OTP request, posting and contact-seller forms is the cheapest verified bot control; Cloudflare's free WAF ruleset covers the baseline.
- Phone OTP is the natural login for Sri Lanka, but every OTP costs money: limit per number, per IP and per device, add back-off and a daily cap, and put Turnstile before the send. (Common practice — no source verified here.)
- Passkeys are worth offering as an optional second step; the first-party Laravel package is pre-1.0, so treat it as young.

---

## 8. Observability and backups

### 8.1 Facts

| Tool | Fact | Source |
|---|---|---|
| Sentry (SaaS) | Developer free (1 user, 5k errors); Team $29/mo ($26 annual), unlimited users, 50k errors, 5M spans, 50 replays; Business $89/mo. Self-hosted licence terms **NOT VERIFIED** in this session | https://sentry.io/pricing/ |
| Grafana Cloud | Free: 10k metric series, 50 GB logs, 50 GB traces, 14-day retention, 3 users. Pro: $19/mo platform fee + usage (metrics from $6.50 per 1k series; logs $0.05 process + $0.40 write + $0.10 retention per GB) | https://grafana.com/pricing/ |
| Prometheus / Loki / OpenTelemetry (self-hosted) | Not researched beyond Grafana Cloud's hosted equivalents — **NOT VERIFIED** | — |
| Laravel-native | Pulse, Telescope, Nightwatch listed as first-party products (pricing not researched) | https://laravel.com/docs/master/releases |
| Managed DB backups / PITR | DigitalOcean page lists no PITR/backup-retention detail — **NOT VERIFIED**; AWS RDS retention — **NOT VERIFIED** | https://www.digitalocean.com/pricing/managed-databases |
| Object storage for backups | R2 $0.015/GB-month (infrequent access $0.01, 30-day minimum); Bunny Storage $0.01/GB single region | https://developers.cloudflare.com/r2/pricing/ · https://bunny.net/pricing/storage/ |

### 8.2 What the evidence favours (interpretation)

- Sentry's free or $29 tier plus Grafana Cloud's free tier covers a start-up at near zero cost; self-hosting the Grafana stack only pays off later.
- Whichever database host is chosen, confirm its PITR window in writing, keep an independent nightly logical dump in a different provider's object storage (cents per GB), and rehearse a restore — none of the providers' backup terms could be verified here.

---

## 9. Open items (everything marked NOT VERIFIED, in one list)

1. Typesense Cloud official hourly prices; Amazon OpenSearch Service and Elastic Cloud prices; Elasticsearch current version.
2. Meilisearch and OpenSearch memory sizing at 1M / 10M documents; Meilisearch v1.56 geo-search details.
3. Typo-tolerance and relevance behaviour on Sinhala / Tamil / Singlish text in every engine (needs a hands-on test).
4. Sri Lankan developer market by technology (no credible source).
5. AWS Mumbai/Singapore prices for S3, egress, ElastiCache, RDS (official), load balancers; DigitalOcean standby-node price, regions, backup/PITR terms; Hetzner Singapore full price list and managed-DB availability.
6. Measured latency from Sri Lankan ISPs to Singapore vs Mumbai; Colombo PoPs of CDNs other than Cloudflare.
7. EXIF/GPS stripping defaults of imgproxy / Cloudflare Images; Thumbor status; imgproxy OSS licence; ClamAV version on clamav.net.
8. Sinhala/Tamil quality of all current LLMs, embedding models, moderation APIs and speech models; `ta-LK` speech locale; image-token counting for OpenAI and Gemini.
9. Google Vision SafeSearch, Azure Content Safety, Azure Translator (paid rate), Google Speech-to-Text prices.
10. OTP rate-limiting reference guidance; SMS OTP cost; Cloudflare rate-limiting rule counts per plan; Sentry self-hosted licence.
11. Flutter 3.50 release; MySQL FULLTEXT and vector behaviour; JSONB vs EAV benchmarks.
