# 12 — Security, performance and SEO

Version 1.0, 25 Nov 2026. Labels as defined in `01-market-overview.md`. This is a strategy; nothing here has been implemented or tested yet.

Note on sources: no security standard was fetched during this research. The OWASP categories below follow the OWASP Top 10 (2021 edition) from general knowledge; confirm against the current edition when the security plan is finalised.

# Part 1 — Security

## 1.1 What we are protecting, and from whom

| Asset | Threat | Who |
|---|---|---|
| Accounts | Takeover; bulk fake sign-ups | Scammers; bots |
| Phone numbers and messages | Scraping; leaks | Marketers; scammers |
| Identity documents (R2) | Theft | Criminals |
| Ads and search | Spam, scams, defacement | Scammers; competitors |
| Our money (OTP cost, AI cost, boosts) | SMS pumping; card testing; abuse of free credits | Fraudsters |
| Staff powers | Misuse; a stolen staff login | Insiders; attackers |
| Reputation | A breach or a visible scam wave | — |

## 1.2 OWASP Top 10 controls

| Risk | Controls |
|---|---|
| Broken access control | A policy check on every model action, on the server. Public ids are non-sequential. Tests that try to read or change another user's ad, conversation, order and draft. Staff permissions as explicit grants. Signed, short-lived links for private files |
| Cryptographic failures | TLS everywhere, HSTS. Passwords with Argon2id. OTPs and tokens stored hashed. Application-level encryption for document numbers, private attributes and TOTP secrets, with the key outside the database |
| Injection | Parameterised queries through the ORM; no string-built SQL; raw fragments reviewed. Search queries built from validated filter objects, never from user strings |
| Insecure design | Threat-modelled flows for sign-in, posting, chat, payment. Staff cannot edit ads (BR6). Money activation only on a verified server callback |
| Security misconfiguration | Infrastructure as code; no debug in production; secrets in a secrets manager; database and search not reachable from the internet; default admin paths not exposed; security headers |
| Vulnerable components | Dependency scanning in CI; monthly updates; framework within its support window (Laravel 13 has security fixes to 17 Mar 2028 [V]) |
| Identification and authentication failures | Section 1.3 |
| Software and data integrity failures | Signed deployments; locked dependency versions; verified payment callbacks; no third-party scripts on pages that show personal data |
| Logging and monitoring failures | Append-only audit log; alerts on unusual staff activity, failed-login spikes and OTP volume; logs kept off the application servers |
| Server-side request forgery | The server fetches no user-supplied URLs. Image processing reads only from our own storage bucket. Outbound traffic from workers restricted to known hosts. As built (K-4-13): the one address a browser gives us, its web push endpoint, is called only on the push services listed in `config/messaging.php`, over https on the standard port, without following redirects |

## 1.3 Authentication and session security

- **OTP:** 6 digits, 5 minutes, single use, hashed at rest; 3 attempts per code; resend after 30 s, then 60 s, then 5 min; daily cap per number, per IP and per device; bot challenge before the first send. These numbers are our starting values [R]; no reference guidance was verified in this research [NV].
- **SMS-pumping defence:** Sri Lankan mobile numbers only (`+94 7x`) for OTP at launch; an alert when OTP sends per hour exceed a threshold; a kill switch per channel.
- **Sessions:** `HttpOnly`, `Secure`, `SameSite=Lax` cookies; rotation on sign-in; 30 days idle for members, 30 minutes idle for staff; "sign out everywhere".
  - As built (K-1-14): the device list and "sign out all other devices". New-device alerts by WhatsApp, then SMS, so a member tricked into reading out a code learns of it. Re-verification before sensitive changes.
- **Staff:** password plus TOTP, mandatory; separate login path; optional IP allow-list; no shared accounts.
- **Account recovery:** by OTP to a verified phone or email. Changing the phone number needs the old number, or a waiting period of 72 hours with notices to the old number and email, so a hijacker cannot move an account silently.
- **Notifications:** new-device sign-in, phone or email change, and password change are always announced on the other channels.

## 1.4 Authorization

- Members act only on their own ads, drafts, conversations, favourites, searches and orders.
- Business roles (owner, manager, agent) are checked per business.
- Staff roles as in `08` §10. Sensitive staff actions (ban, refund, role change, data export) need a reason and are audited; refunds and role changes need a second person.
- Every authorization rule has an automated test for the "not allowed" case.

## 1.5 Rate limiting and abuse control

| Action | Limit (starting values [R]) |
|---|---|
| OTP send | See 1.3 |
| Phone reveal | Guests: 5 an hour after a bot check; members: 30 a day; raised with trust level. As built (K-4-03): the two limits and the bot check; the same ad again within a day costs nothing; trust levels later |
| First messages to new sellers | 20 a day for new accounts. As built (K-4-07): accounts younger than 14 days, 10 an hour and 20 a day (`first_messages_new`); older ones 50 a day [A] (`first_messages`) |
| Ad posting | 5 a day for new private accounts; category free limits (BR2) |
| Search | Per IP and per session, generous; stricter on deep paging to deter scraping |
| Reports | 20 a day. As built (K-4-07): the same report again while it is open does not count |
| API tokens | Per token and per route |
| Login attempts | Per account and per IP with back-off |

Limits live in configuration, are enforced in Valkey, and return clear messages. Cloudflare's WAF (a free managed ruleset on every plan [V]) and Turnstile (free, unlimited [V]) sit in front.

**As built (K-1-15, 27 Nov 2026).** The limits are named in `apps/api/config/limits.php` with these starting values. The counters are in the cache store (`cache.limiter`: Valkey in production). Every refusal is a 429 that says which limit was reached and when to try again, in the person's language. Staff sign-in counts per account and address with an hourly ceiling per address. The kill switch per OTP channel (§1.3) is a feature flag (`otp_whatsapp`, `otp_sms`) that super administrators turn off with a reason.

## 1.6 Web protections

- **CSRF:** framework tokens on every state-changing request; `SameSite` cookies; the API uses bearer tokens, not cookies.
- **XSS:** React escapes by default; no raw HTML from users; user text is plain text with line breaks only; a Content Security Policy without inline scripts; Trusted Types where supported.
- **Clickjacking:** `frame-ancestors 'none'`.
- **Other headers:** HSTS, `X-Content-Type-Options`, a strict Referrer-Policy, a Permissions-Policy that denies what we do not use.
- **Open redirects:** only relative return paths accepted. As built (K-1-10): the website's sign-in accepts only a path inside `/en`, `/si` or `/ta` as its `next` (`apps/web/src/lib/auth/redirect.ts`, tested with the usual tricks).

**As built (9 Dec 2026, `SECURITY-REVIEW-2026-12.md`).**
- Every website page and every back-office page sends HSTS, `nosniff`, a strict Referrer-Policy, a Permissions-Policy, `X-Frame-Options: DENY` and `frame-ancestors 'none'` (`apps/web/src/lib/edge/policy.ts`, `StaffSecurityHeaders`).
- **Deviation [A]:** "a Content Security Policy without inline scripts" does not hold. The public pages are prerendered and kept at the edge, so there is no per-request nonce, and Next.js writes inline scripts of its own.
  - Enforced now: no framing, no plugins, no `<base>`, forms to this site only.
  - Sent as report-only: the full source list, with `script-src 'self' 'unsafe-inline'` plus Turnstile.
  - It will be enforced once staging shows it blocks nothing.
- Trusted Types: not yet.

## 1.7 File upload and image processing

1. Uploads go directly to a private bucket through a pre-signed URL limited in size, type and time.
2. The worker checks the real file type from its content, decodes the image with a hardened library (libvips), rejects anything over size or pixel limits (decompression bombs), and **re-encodes** it. The original is discarded.
3. Metadata, including GPS location, is removed. This is asserted by an automated test, because tool defaults were not verified [NV]. A phone photo with GPS would otherwise reveal a seller's home.
4. Only images are accepted on ads. Documents for verification (R2) are PDF or image, virus-scanned with ClamAV (allow about 3 GB of memory [V]), stored privately, opened only through short-lived signed links, and deleted 30 days after the decision.
5. The image processor runs in a container without network access to internal services; resize URLs are signed so nobody can request arbitrary sizes.
6. Images are served from a separate domain without cookies.

**As built (K-2-03, K-2-04).**
- Points 1 to 3 are in place, on the API's own server until R2: see 10 §8.
- The type is read from the bytes. Pixel count is checked before decoding. The image is re-encoded and the original deleted.
- A test asserts that a photo with GPS comes out without it.
- The phone also reduces the photo before upload, which drops its metadata before it leaves.
- Photo links answer with `nosniff`, a sandboxing CSP and `Cross-Origin-Resource-Policy: same-site`, and start no session.
- Not yet built:
  - the separate cookieless image domain and the processor container without network (5, 6) wait for hosting;
  - GD stands in for libvips [A].

## 1.8 API protection

Versioned; token scopes; per-token limits; idempotency keys on writes; request size limits; schema validation on every input; no mass assignment; consistent error bodies that reveal nothing internal; pagination by cursor with a maximum page size.

## 1.9 Audit logging

Recorded for every staff action and for security events on member accounts: who, what, on what, before and after, when, from where. The application cannot alter or delete entries. Reviewed weekly for unusual patterns (a moderator opening many profiles without decisions; exports; mass removals). Retention in `11-database-design.md` §13.

## 1.10 Data privacy

The legal duties are listed in `06-sri-lanka-market-requirements.md` §9 [O]. Engineering commitments:

| Principle | Implementation |
|---|---|
| Collect less | No date of birth, gender or address at sign-up. NIC only for those who choose verification |
| Purpose and consent | A consent ledger; marketing off by default; consent read at send time |
| Retention | One configuration file drives the nightly retention job; periods quoted in the privacy notice. As built (K-4-19): `config/retention.php` and `retention:run`, with a count per rule in the audit log; records under an open case are held. As built (K-4-20): a legal hold keeps what a request from an authority names, a member whole, until the hold ends |
| Access and erasure | Self-service export and deletion, tracked with a due date. As built (K-4-18): a JSON copy in a ZIP, with the same sections as CSV spreadsheets (10 Dec 2026), kept 7 days, downloaded after a fresh code; closing at once, erasure after 30 days; requests by email or letter entered and tracked in the back office |
| Location privacy | City-level location on ads; map pins are approximate; photo GPS removed |
| Phone privacy | Numbers behind a logged, limited reveal; chat-only option |
| Processors | A vendor register; contracts with hosting, SMS, WhatsApp, payment, email and AI providers |
| Cross-border | Every data store's country is known and listed; the lawful basis for hosting abroad is a legal task before 1 Jan 2027 |
| Breach response | An incident procedure, an on-call contact, the ability to notify affected users in bulk; draft rules expect notice to the Authority within 72 hours [O] |
| Staff access | Least privilege; message contents visible to moderators only when reported; all access logged. As built (K-4-20): requests from authorities only by the super administrator (`legal.handle`); a copy of a member's data for an authority is downloaded with a reason, and audited |
| Analytics | First-party; no advertising trackers; identifiers hashed. As built (K-4-25): no identifier is kept at all, only a random id per browser tab; events and their properties are an allow-list; Global Privacy Control and Do Not Track are honoured |

## 1.11 Security work in the delivery process

- Threat review at the design of each sensitive feature.
- Static analysis, dependency and secret scanning in CI.
- Security tests alongside feature tests (access control, limits, uploads).
- An independent penetration test before public launch and before payments go live.
- A published contact for reporting vulnerabilities.

# Part 2 — Performance

## 2.1 Targets

Mobile, 75th percentile of real users: **LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1**. Server time for search under 300 ms. Reference device: a mid-range Android phone on mobile data. These are the thresholds commonly published for Core Web Vitals; they were not re-fetched in this research.

Context: Sri Lanka's median mobile download speed is 59 Mbps [V], but the median hides weak signal and data-conscious users. We budget for a slow connection.

## 2.2 Budgets (enforced in CI)

| Page | JavaScript (compressed) | Images above the fold | Requests before interactive |
|---|---|---|---|
| Home | ≤ 130 KB | ≤ 150 KB | ≤ 25 |
| Results | ≤ 150 KB | ≤ 200 KB | ≤ 30 |
| Ad page | ≤ 150 KB | ≤ 250 KB | ≤ 30 |

A build that exceeds a budget fails. Budgets are our starting values [R].

**As built (K-3-19, 1 Dec 2026):**
- `npm run perf:weigh` in `apps/web` checks the byte budgets on a running site and fails over budget. There is no CI pipeline to run it in yet.
- Measured: results and ad pages pass. The home page's JavaScript is 143.7 KB, because React and Next.js alone take 128.5 KB; `18` D20 asks the owner to set the home budget to 150 KB.
- Ad photos have a 1280 px size for screens, offered with `srcset`, because the 2048 px master was twice the ad page's image budget.
- Details: `apps/web/perf/RESULTS.md`.

## 2.3 Techniques

| Area | Approach |
|---|---|
| CDN | Cloudflare, with a Colombo data centre [V]. Guest HTML cached at the edge for short periods with stale-while-revalidate; purged when an ad changes |
| Rendering | Server-rendered HTML for public pages; the page is readable before JavaScript runs; hydration deferred for below-the-fold parts |
| Images | Sizes generated on demand and cached for a year; WebP or AVIF by browser support; `srcset` for the screen; explicit width and height (no layout shift); the first image prioritised, the rest lazy |
| Upload | Photos reduced on the phone before upload (2048 px), which also saves the seller's data |
| Fonts | Sinhala and Tamil fonts are large: subset them, self-host, `font-display: swap`, and fall back to system fonts. Measure before shipping a web font at all |
| JavaScript | Route-level code splitting; no heavy libraries on public pages; the chat and posting bundles load only when opened |
| Lazy loading | Images, similar ads, reviews, maps |
| Data saver | An option, also triggered by the browser's save-data signal: smaller images, no previews. As built (K-4-23): a switch in the footer, kept on the device; lazy photos below the first are not loaded (cards, an ad's later photos, "Show all photos" on a tap) |
| PWA | An installable shell cached on the device; ad pages viewed recently open offline. As built (K-4-23): a manifest for each language; the service worker keeps the offline page of each language, the home pages and the last 30 ad pages, network first |

## 2.4 Database and queries

- The search engine answers result pages; MySQL answers by primary key or a covering index.
- No N+1 queries: eager loading enforced in tests; a query-count budget per page type in CI.
- Counters updated in memory and flushed in batches. As built (K-4-17): an ad's views, reveals, chats and saves go to a Valkey hash (`HINCRBY`) and are written each minute by `listings:stats-flush`; a flush that stops is picked up by the next, so no count is lost.
- A connection pooler; slow-query logging with a weekly review.
- Read replica for reports and exports when load requires it.

## 2.5 Caching layers

Listed in `10-technical-architecture.md` §6. Principles: cache what is expensive and identical for many users (category tree, guest pages, facets for common queries); never cache personal responses at the edge; invalidate by event, not by guesswork.

## 2.6 Search indexing

- Event-driven updates, batched; an ad is searchable within seconds of approval.
- Removal from the index is immediate when an ad is sold, expired or removed (this directly prevents "outdated listings").
- A lag alert when the index queue falls behind.
- A full rebuild runs into a new index and swaps atomically, so search stays up.

## 2.7 Queues

Separate queues by urgency: `otp` and `chat` (seconds), `default`, `media`, `search`, `notifications`, `ai`, `reports`. Each with its own worker count, timeout and retry policy; failed jobs are visible and replayable; long jobs are idempotent.

## 2.8 Horizontal scaling

Application servers are stateless (sessions and cache in Valkey, files in object storage), so capacity is added by adding servers. The full path is in `10` §16. A load test before launch simulates ten times the expected launch traffic and a boost-day spike.

# Part 3 — SEO

Evidence base: ikman's SEO is strong — three language trees, deep location × category × brand pages, editorial text and FAQs on category pages [V]. We will not outrank it on head terms soon. The realistic targets are **long-tail queries** (model + year + town), **Sinhala and Tamil queries**, and **fresh, well-structured ad pages**.

## 3.1 Rendering and crawlability

- Server-side rendering for every indexable page; content present in the initial HTML.
- Clean, stable URLs (`09` §3). Filters that create near-infinite combinations are not crawlable links.
- Pagination with real links; "load more" also updates the URL.

## 3.2 Structured data

| Page | Schema.org types |
|---|---|
| Ad page — goods | `Product` with `Offer` (price, `priceCurrency` LKR, `availability`, `itemCondition`), images, seller as `Person` or `Organization` |
| Ad page — vehicles | `Car` / `Vehicle` with mileage, fuel, transmission, model year, plus `Offer` |
| Ad page — property | `RealEstateListing` with an appropriate residence type, plus `Offer` |
| Every page | `BreadcrumbList` |
| Results pages | `ItemList` |
| Shop pages (R2) | `Organization` / `LocalBusiness`; `AggregateRating` only when real reviews exist |
| Site | `WebSite` with `SearchAction`; `Organization` |

Structured data must match what is visible. Which rich results Google currently grants for classified listings was not verified in this research [NV]; validate with the search engines' own testing tools during Phase 3.

**As built (K-3-15, 30 Nov 2026).**
- Ad pages: `Product` + `Offer` with condition and seller, and `BreadcrumbList`.
- Results pages: `BreadcrumbList` + `ItemList`.
- Home: `WebSite` with `SearchAction`, and `Organization`.
- Breadcrumbs are drawn on the page from the same list as their structured data.
- A validator in the website's tests checks every type.
- `Car` and `RealEstateListing` wait for the catalogue to name vehicle and property categories [A].

## 3.3 Canonical URLs and duplicate content

| Situation | Rule |
|---|---|
| Sort order, page size, tracking parameters | Canonical to the clean URL |
| Filter combinations | Only a whitelisted set is indexable (for cars: brand; brand + model; brand + model + year; plus place). All others `noindex, follow`, canonical to the nearest indexable page |
| Same ad reachable by several paths | One canonical ad URL |
| Three languages | Each language version is canonical to itself, with reciprocal `hreflang` (`en-LK`, `si-LK`, `ta-LK`, `x-default`) |
| Thin landing pages | A category × place page is indexable only above a minimum number of live ads (start: 5); below it, `noindex` |
| Seller profiles | As built (K-2-13): the first page of a profile is indexable from 5 live ads [A]; other pages and thinner profiles are `noindex, follow` |
| Duplicate ads | Prevented at posting (`LST-09`); helps users and SEO alike |
| Dealer copies of the same text | Unique titles generated from attributes; quality score lowers near-identical ads |

**As built (K-3-14, 30 Nov 2026).**
- Results pages have one address each:
  - `/{lang}/ads`;
  - `/{lang}/ads/{place}`;
  - `/{lang}/ads/{place or sri-lanka}/{category}`;
  - `…/{brand}/{model}`, where the category's form has an item pair.
- `?category=` and `/ads/sri-lanka` redirect (308) to their address.
- Indexed: a page whose address is its path alone, with at least 5 live ads. Words, other filters, order and page are "noindex, follow" with the path as canonical.
- Year is not yet part of an indexable address [A].

## 3.4 Sitemaps and robots

- XML sitemap index: static pages; categories; category × district and × city pages that pass the threshold; shop pages; live ads split into files of at most 50,000 URLs, by recency; image entries for ads.
- Updated incrementally; `lastmod` is accurate; expired and sold ads removed at once.
- `robots.txt` disallows account, messages, posting, staff, API, search-with-arbitrary-parameters and reveal endpoints.
- Crawl budget: fresh ads are linked from category pages and the sitemap so they are found within hours.

**As built (K-3-16, 30 Nov 2026).**
- `/sitemap.xml` indexes `pages.xml` (static pages and results pages with 5 or more live ads) and `ads-<n>.xml` (live ads by fixed id ranges of 10,000, with cover photos).
- Every address is listed in the three languages, with hreflang.
- A file is dated by the last change in its range.
- robots.txt as above, on the website; the API host closes everything but ad photos.

## 3.5 Category and location SEO

- Title pattern: *"Used Toyota Axio for sale in Kandy — 84 ads | Marketeka"*; equivalent natural phrasing written by native speakers in Sinhala and Tamil, not translated word for word.
- One H1; a short, useful intro per major category and place (written once by people, not generated in bulk); internal links to sub-places, brands and popular models.
- Place pages for provinces, districts and cities; Colombo areas as cities with aliases.
- Price and count summaries on category pages once data exists ("median asking price") — unique content competitors cannot copy.

## 3.6 Ad page SEO and lifecycle

| State | Behaviour |
|---|---|
| Live | Indexable; title from the seller's title plus place; description from the first lines; images with descriptive alt text built from attributes |
| Sold or expired, recent | Page stays for 30 days with a clear "No longer available" banner, `noindex`, and links to similar live ads — users arriving from old links are helped |
| After 30 days | HTTP 410 (gone), with a helpful page offering similar ads |
| Removed for breaking rules | HTTP 410 immediately |

**As built (K-2-12).**
- The API answers each state as in the table (`GET /api/v1/ads/{id}`: 200, 200 with `available: false`, 410, or 404 for ads not on the site).
- The website follows it. A streamed page would answer 200, so since K-3-17 the website's proxy asks `GET /api/v1/ads/{id}/state` first and draws a gone ad's page with 410 and an unknown one with 404. The gone page offers similar live ads. If the API does not answer within 1.5 s, the page still says it in words with `noindex`.
- The page's title is the seller's title and the town. Canonical and hreflang links are set, and an old slug redirects.
- Structured data is Product + Offer + BreadcrumbList; vehicle and property types wait for the catalogue to name them [A].
- An ad is cached for about a minute on the website; since K-3-18 the API's hook clears it at once, and since 10 Dec 2026 the seller's profile with it.
- An address no page answers gets the 404 status from the website's proxy before the page streams (10 Dec 2026).

## 3.7 Sinhala, Tamil and English SEO

- Real translated pages: headings, category names, place names, attribute labels and values in each language. The seller's text stays in its original language, marked with a `lang` attribute.
- Slugs in Latin letters for all languages (shareable, stable); visible text in the page's language.
- Popular romanised queries are mapped through the synonym dictionary so the on-site search answers them; pages are not created for romanised spellings.
- Machine-translated ad text (R3) is shown on request and **not** indexed, to avoid low-quality duplicate pages.

## 3.8 Performance, mobile and trust signals

- Core Web Vitals are a ranking input and a user need; Part 2 applies.
- Mobile layout is the primary layout.
- Clear contact, terms, privacy, safety and rules pages; real business details in the footer.

## 3.9 Content

- A safety centre and buying guides per depth category (vehicle transfer checklist, rental advance guidance), written with care in three languages. Useful to users, linkable, and aligned with the trust position.
- No bulk AI-generated landing pages.

## 3.10 Measurement

Search Console and Bing Webmaster for all three language trees; weekly review of indexed pages against live ads, crawl errors, zero-result on-site queries (to grow the dictionary), and Core Web Vitals from real users.
