# Performance pass and gate G1 (K-3-19)

Measured 1 Dec 2026 on the built website (`next build`, `next start`) against a second API with its own database: 60 sample ads in four categories and three languages, each with three photos through the real pipeline. The budgets are in `docs/marketplace-research/12-security-performance-and-seo.md` §2.2.

**G1** (`15-development-roadmap.md` §5) asks: *do the Next.js public pages meet the performance budget?* The short answer:

- **Results and ad pages:** they meet the byte budgets.
- **Home page:** it does not, by 14 KB of JavaScript. The framework alone (React and Next.js) is 128.5 KB of the home page's 130 KB.
- **Lab timings (9 Dec 2026):** home pages are within the 2.5 s LCP target in the lab; results and ad pages are not (3.2–3.8 s), for reasons this laptop explains only in part. See "Lighthouse lab".

## Byte budgets (deterministic: `npm run perf:weigh`)

| Page | JavaScript (gzip) | Images above the fold | Requests before interactive | Result |
|---|---|---|---|---|
| Home `/si` | **143.7 KB** of 130 | 23.8 KB of 150 | 12 of 25 | **Over: JavaScript** |
| Results `/en/ads/sri-lanka/cars` | 144.5 KB of 150 | 24.2 KB of 200 | 12 of 30 | Pass |
| Results `/ta/ads/kandy` | 144.5 KB of 150 | 23.8 KB of 200 | 12 of 30 | Pass |
| Ad, land, Sinhala | 144.4 KB of 150 | 208.4 KB of 250 | 11 of 30 | Pass |
| Ad, house for rent, Tamil | 144.4 KB of 150 | 178.8 KB of 250 | 11 of 30 | Pass |

**Since then:** K-4-01 (3 Dec 2026) made "Chat" on the ad page open a message box. The ad page weighed 145.5 KB of 150 after it, 1.1 KB more (local sample data, built site) [O]. The home page is unchanged at 143.7 KB.

The second part of K-4-01 (3 Dec 2026) put the unread-messages count in the navigation, on every page. That cost 0.3 KB on each page [O]:

- home: 144 KB of 130, still over (D20);
- results: 144.8 KB of 150;
- ad page: 145.8 KB of 150.

K-4-11 (6 Dec 2026) put the heart that saves an ad on every card and on the ad page, with the browser's list of saved ads; K-4-09, K-2-13 and K-4-10 came before it. Weighed again after it (`npm run perf:weigh`, the built site with the local API) [O]:

- home: 145.2 KB of 130, still over (D20);
- results: 146 KB of 150;
- ad page: 146.7 KB of 150.

K-4-12 (6 Dec 2026) put "Save search" on the results pages. Weighed again after it [O]:

- results: 148.7 KB of 150. One more file; the page's own script (the hearts and "Save search") is 5 KB. **1.3 KB is left:** the next part a results page draws in the browser needs room made first, for example by drawing its icons on the server;
- home 145.2 KB and ad page 146.7 KB, unchanged.

The design pass (8 Dec 2026, `09` §2) changed the look of the shell, the cards and the three public pages. To keep it off the pages' JavaScript, the new icons are drawn only on the server (`CategoryIcon` for the categories, `PageIcon` for "See all" and the filters; `FilterSheet` gets its icon as a prop), and the ad page's contact bar is positioned by a server-drawn wrapper in `AdView` rather than by `ContactActions`. Weighed after it (`npm run perf:weigh`, the built site with the local API) [O]:

- home: 145.5 KB of 130, over (then D20 raised the ceiling to 170 KB);
- results: 146.6 KB of 150 (now 175 KB);
- ad page: 149.9 KB of 150 (now 175 KB). Every shape in `Icon` still ships with each client component: give a server-only part its icons from `PageIcon` or `CategoryIcon`.

Weighed again on 9 Dec 2026, after the home band (D23), the palette (D24), the heading font (D22), category icons from the back office, draft autosave (K-2-09) and the price period (K-2-10). Same method; the built site with the local API [O]:

| Page | JS (gz) | Requests | HTML (gz) | CSS (gz) | Result |
|---|---|---|---|---|---|
| Home `/si`, `/en` | 145.7 KB of 170 | 10 of 25 | 41.4 KB, 39.4 KB | 10.6 KB | Pass |
| Results `/en/ads/sri-lanka/cars`, `/ta/ads/kandy` | 146.8 KB of 175 | 10 of 30 | 31.8 KB, 29.7 KB | 10.6 KB | Pass |
| Ad, sale, Sinhala; ad, rent, Tamil | 150.1 KB of 175 | 10 of 30 | 25 KB, 23.3 KB | 10.6 KB | Pass |

- The JavaScript hardly moved (+0.2 KB on each page): the design work stayed on the server.
- The home page's HTML grew from about 20 KB to 41 KB compressed.
  - What people see in it is still 13.4 KB.
  - The rest is the page data Next.js sends with it (24 KB): the rendered tree again, mostly the drawn icons (378 shapes in the category tiles and the band's bubbles) and their class names.
  - There is no HTML budget. If the real-phone check (Q32) finds the home page slow, the first saving is to draw fewer icons on it, for example dropping the band's six bubbles (about 5 KB raw each copy).
- English pages also fetch the heading font (12 KB) when a heading is drawn. It is not preloaded, so the weigher does not count it.

## Small phones: every page at 360 px (`npm run perf:fit`, 9 Dec 2026)

`scripts/perf/fit.mjs` opens pages in Chrome as a 360 px phone and reports anything past the screen's edge, and buttons, links or headings whose words are cut or spill out (`09` §7 item 5). It measures against the screen, not the page: a phone browser widens a page to fit content that is too wide.

**Before:** every public page scrolled sideways, in every language [O]:

| Language | Page width at 360 px | Cause |
|---|---|---|
| English | 363 px | The top bar: name, three language buttons and the bell need 363 px |
| Sinhala | 401 px | The same, and the language buttons are wider (Sinhala and Tamil pages are 17 px based, so rem sizes grow 6%) |
| Tamil | 473 px | The name மார்க்கெட்டேகா is 199 px, against 105 px for "Marketeka" |

With the top bar fixed, three more causes showed in Tamil and Sinhala:
- the results list had no column rule on phones, so one long word could widen it;
- the badge word சரிபார்க்கப்பட்டது ("verified") is about 130 px, wider than a card's text in the home page's two columns;
- on the home page, "New ads" and "See all" do not fit one line in Tamil (178 + 192 px in 326).

In the bottom bar, the bold செய்திகள் (Messages, on its own page) was about 78 px in a 72 px place.

**What changed:**
- On phones the language switch is one button (the current language) that opens the three, each in its own name. From 640 px, the three side by side as before.
- On phones the name is a size smaller (in Tamil, two), and the bar's sides narrower. Should the name still not fit, it ends with "…" rather than widen the page.
- The results list has one fixed column on phones.
- A badge is never wider than its card: its words wrap, and a single word longer than the card breaks as a last resort.
- "See all" goes under the title, at the right, when both do not fit one line.
- The bottom bar marks the current place by colour and the bar above it, no longer also in bold.

**After:** 81 pages fit, 27 in each language [O]:
- the public pages: home, results by category and by place, an ad for sale and one for rent, sign-in, prices, rules, safety, help, about;
- signed in: posting (category, details, photos, place and contact, check, a rent ad's details), account, My ads, your data, blocked members, messages, notifications and their settings, saved ads, saved searches, recently viewed.

Measured with Windows' Sinhala and Tamil fonts. Android's Noto fonts may be a little wider or narrower [NV]; the K-2-24 sessions look at real phones.

**Weight:** the phone's language button (a disclosure that closes on a tap outside it or Escape) added 0.5 KB of JavaScript to every page. Weighed after it [O]: home 146.2 KB of 170, results 147.2 KB of 175, ad page 150.6 KB of 175; CSS 10.7 KB.

**Not caught by the check:** the search box's hint is cut on a phone in Sinhala ("ඔබ සොයන්නේ කු…"), and probably in Tamil, whose hint is longer [NV]. A hint cannot wrap, and its text cannot be smaller than 16 px without phones zooming in. A shorter hint is for the native-speaker review.

The WebSocket library (pusher-js, 17.5 KB gzip) is a chunk of its own, which no page lists up front. It loads only on a Messages page, for a member, when live delivery is on.

Images are those the reference phone (412 px wide at 1.75×, Lighthouse's mobile profile) takes from each `srcset`. A sharper phone (2.625×) takes the same files. Sinhala and Tamil pages download no font; English pages fetch the 12 KB heading font, not preloaded (D22). The HTML holds every page's heading and text (13–20 KB compressed until 8 Dec; see 9 Dec above for the page data that came with the drawn icons).

### Where the JavaScript goes

| Part | KB (gzip) | Pages |
|---|---|---|
| React, the Next.js runtime and router (5 files) | 128.5 | all |
| The top bar's client parts: notification bell, language switch, toasts | 8.8 | all |
| The API client in the browser (openapi-fetch) | 3.5 | all |
| Search box suggestions and "continue" (home) | 2.8 | home |
| Filters and sort (results) | 3.6 | results |
| Owner's strip and contact actions (ad page) | 3.5 | ad |

The home budget (130 KB) is below what the framework costs before any feature: 128.5 KB, then 2.8 KB for the search box. Removing all of our own shared code would still leave the home page at about 131 KB.

**Decided by the owner, 8 Dec 2026 (`18` D20):** an attractive, modern design comes first, and going over the first budgets for it is accepted. The JavaScript ceilings are now 170 KB for the home page and 175 KB for results and ad pages ([A], `scripts/perf/budgets.mjs`). Keep weighing every change that adds client code: the ceilings still catch a large slip, and the real-phone check (Q32) decides whether the pages are fast enough.

## Photos (the change this pass made)

The ad page showed each photo's 2048 px master. Our pipeline (GD, WebP quality 82), on synthetic phone photos tuned to compress like real ones (made like `spikes/ad-page/scripts/make-images.mjs`), gives these sizes:

| Longer side | 2048 | 1600 | **1280** | 1024 | 800 | 480 |
|---|---|---|---|---|---|---|
| Size | 525–572 KB | 266–298 KB | **179–201 KB** | 130–146 KB | 58–62 KB | 11–12 KB |

**The master was twice the ad page's image budget (250 KB).** The pipeline now also makes a 1280 px "screen" size, and since 10 Dec 2026 an 800 px "medium" size (D26). The ad page offers the thumbnail, medium and screen sizes in `srcset`, with `sizes` set to the page's column; the master is offered only for photos processed before the screen size.

Why 1280 px and not 1024: a phone 412 px wide at 2.6× needs about 1,080 px. With only 1,024 px on offer, the browser would take the next size up, the 2048 px master.

## Server time for search (target: under 300 ms)

Not settled on this machine; what was measured:

- **Meilisearch's own time:** 7–30 ms per search with facets (60 ads; the relevance set's 2,000 ads were similar).
- **Queries per warm search request:** 24.
  - 17 are reads from the cache store. They were MySQL reads in this run; production uses Valkey.
  - The rest are a few lookups by key: places, the ads' cards.
- **Wall time:** on this laptop, with both websites, both APIs, MySQL and Meilisearch running, the same request took from 0.3 to 2 s. One database query took about 9 ms, through Docker on Windows. These numbers describe the laptop, not the code.

**Estimate [A]:** with Valkey, a database on the same network (about 1 ms a query) and PHP-FPM with OPcache, a search takes 70–110 ms. A load test on the staging server (Phase 3's testing row in `15`) is what settles it.

### Found and fixed by measuring

- **A category's form was rebuilt on every call by id (7 queries each).** Search, the filters, ad cards, ad pages and the indexer all ask for it. `FormDefinitions::byId()` is now cached like `bySlug()`, and kept for the rest of the request. A warm search request went from 45 queries to 24.
- **The ad page kept an API time-out for minutes.** A slow moment of the API made the page say the ad was no longer available until the cache expired. `getAd()` now keeps a failed answer for seconds, as search does.

## Lighthouse lab (9 Dec 2026)

Lighthouse 13.6.0, mobile, its default slow-4G profile (150 ms, 1.6 Mbit/s, CPU slowed 4×), three runs a page, the median. Same machine and data as above, with search on its database fallback (`SEARCH_ENGINE=null`) because Meilisearch was not running [O].

| Page | Score | LCP | TBT | CLS | Accessibility | SEO |
|---|---|---|---|---|---|---|
| Home, Sinhala | 79 | 1.0 s | 761 ms | 0 | 100 | 100 |
| Home, Tamil | 89 | 1.3 s | 369 ms | 0 | 100 | 100 |
| Home, English | 81 | 1.6 s | 643 ms | 0.001 | 100 | 100 |
| Results, English (cars) | 78 | 3.8 s | 465 ms | 0 | 98 → 100 | 92 |
| Results, Tamil (Kandy, all ads) | 68 | 3.8 s | 782 ms | 0 | 98 → 100 | 92 |
| Ad, Sinhala (car for sale) | 71 | 3.4 s | 685 ms | 0 | 100 | 92 |
| Ad, Tamil (to rent) | 77 | 3.2 s | 672 ms | 0 | 100 | 92 |

Targets (`12` §2.1) are for real users at the 75th percentile: LCP at most 2.5 s, INP at most 200 ms, CLS at most 0.1. The lab gives LCP and CLS directly; TBT stands in for INP, without a target of its own.

**Found and fixed by this run:**
- **Layout shift on results and ad pages (CLS 0.13–0.19).** The footer sat right under the header until the streamed content arrived, then jumped. The page's `<main>` now fills the screen's height (`min-h-svh`). CLS is 0 on every page.
- **The ad page failed to render its "posted … ago" line** (a Next.js prerender error: the time was read outside a cache). The time now comes with the cached ad.
- **Search answered an error with `SEARCH_ENGINE=null`.** Laravel's `env()` turns the word `null` into nothing, so the setting fell back to Meilisearch. Fixed in `config/search.php`, with a test.
- **Heading order (accessibility 98).** On a phone the filters' heading is hidden, so the cards' `h3` followed the page's `h1`. The count of results is now the `h2`; saved and recently viewed ads title their cards `h2`.

**What the numbers say:**
- **TBT is inflated by this laptop [O].** Lighthouse rated its CPU at a benchmark index of 741; the 4× slowdown is calibrated for a faster desktop. A bracket run at 2× gave TBT of 50–510 ms and scores of 79–96 on the same pages (before the fixes above). A mid-range phone sits between the two [A].
- **Results pages:** the largest paint is the streamed results, 1.4–1.7 s after the first paint (the page's frame paints at 1.0–1.3 s). In this run it was the "Search is limited" notice of the database fallback, waiting on PHP's built-in server and a SQLite search. With Meilisearch, Valkey and PHP-FPM, that wait should shrink [A]; staging settles it.
- **Ad pages:** the largest paint is the first photo. The browser waits about 0.5 s to start it, then spends 0.6–1.0 s downloading it. A phone 412 px wide at 1.75× needs about 720 px, and `srcset` offered 480 px or 1280 px, so it took the 1280 px one (about 190 KB).
  - **Fixed 10 Dec 2026 (D26):** the pipeline now also makes an 800 px "medium" size (about 60 KB), and the ad page offers it. Such phones now take it: about 130 KB less before the largest paint, roughly 0.6 s on the lab's 1.6 Mbit/s line [A]. That would bring the lab LCP from 3.2–3.4 s to about 2.6–2.8 s [A]. Not measured again yet; the rest is the 0.5 s wait before the photo starts.
  - Phones that need more than 800 px (412 px at 2.625×, about 1,080 px) still take the 1280 px size. Older photos get the new size from `php artisan listings:photo-sizes`.
- **SEO 92: `meta-description` reported missing.** It is not missing. Next.js streams metadata into the body for browsers it does not list as bots; for Googlebot and the other listed crawlers it is in `<head>` [O]. Whether WhatsApp's and Viber's link previews are on that list is not verified [NV].

The phone check that settles LCP (Q32) is still needed: a mid-range Android phone on mobile data, with Chrome's remote DevTools.

## Not measured

**A real phone.** Core Web Vitals targets are for real users at the 75th percentile, and Lighthouse's slow-4G profile is far below Sri Lanka's median mobile speed (`12` §2.1). The deciding check is the one Q32 asks: LCP measured on a mid-range Android phone over mobile data, with Chrome's remote DevTools.

## How to repeat

```bash
# 1. An API with its own database and photos (never a working database):
#    MySQL database marketeka_perf, MEDIA_ROOT in a temporary folder, Meilisearch, SEARCH_INDEX_PREFIX=perf_,
#    then: php artisan migrate:fresh --seed; PERF_PHOTOS=<folder of JPEGs> php artisan db:seed --class=PerformanceSampleSeeder;
#    php artisan search:rebuild; serve it (from public/: php -S 127.0.0.1:8100 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php)
# 2. The website against it:
NEXT_PUBLIC_API_URL=http://127.0.0.1:8100 API_URL=http://127.0.0.1:8100 npm run build
NEXT_PUBLIC_API_URL=http://127.0.0.1:8100 API_URL=http://127.0.0.1:8100 npx next start -p 3107
# 3. Weigh (exits 1 when a page is over budget) and run Lighthouse (reports in perf/lab/, not committed):
npm run perf:weigh -- http://127.0.0.1:3107 home=/si results=/en/ads/sri-lanka/cars ad=/si/ad/<slug>-<id>
RUNS=3 npm run perf:lab -- http://127.0.0.1:3107 home=/si results=/en/ads/sri-lanka/cars ad=/si/ad/<slug>-<id>
```

In Git Bash on Windows, put `MSYS_NO_PATHCONV=1` before these commands, or `home=/si` reaches the script as a Windows path. Warm each page once before weighing: the first request fills the caches.
