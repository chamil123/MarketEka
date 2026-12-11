# Load test (K-L-02): the script, a first local run, and the run on staging

K-L-02 asks for a load test at ten times the expected launch traffic, with chat and search under load (`12` §2.8: ten times launch traffic and a boost-day spike). The real test needs staging (K-1-03): servers like production's, Valkey, Meilisearch and PHP-FPM. This page has:

- the script;
- what a local run on 9 Dec 2026 showed, and what it cannot show;
- how to run the test on staging.

## The script

`npm run perf:load -- <site> <api> [rate per second] [seconds]` (`scripts/perf/load.mjs`). Nothing to install: it uses Node's own `fetch`.

- **Open model.** Requests start at a fixed rate whatever the answers' speed, as visitors arrive. A slow server builds a queue instead of slowing the test down.
- **The mix [A]:**

  | Kind | Weight | What it is |
  |---|---|---|
  | `ad` | 35 | An ad page from the website |
  | `results` | 30 | A results page from the website |
  | `home` | 10 | A home page from the website |
  | `search` | 10 | `GET /api/v1/search`, as the browser calls it when filters change |
  | `suggest` | 10 | `GET /api/v1/search/suggest`, typing in the search box |
  | `reveal` | 5 | `POST /api/v1/ads/{id}/contact`, showing a seller's number |

  Change it with `MIX='{"ad":40,...}'`. The language of each request is picked at random from en, si and ta. The ads, categories and places come from the API (`GET /search?sort=newest`), so it runs against any data.
- **The report:** per kind, how many answered, refused (4xx), were limited (429) or failed (5xx, network, time-out), and the 50th, 95th and 99th percentile times. `MAX_IN_FLIGHT` (500) caps the requests waiting at once; `TIMEOUT_MS` (30,000) ends one.
- **Not covered: chat.** It runs over the live connection (Reverb, WebSockets) and needs its own test [NV].

## Expected traffic [A]

No traffic estimate exists in the blueprint, so these are assumptions:

- launch in three districts with about 3,000 ads (`15` §4);
- 30,000 page views a day at launch;
- 10% of a day's views in the busiest hour: 3,000 an hour, about 0.8 a second;
- two API calls from the browser for every page view (filters, suggestions, the heart, the view count).

So the test targets:

| Run | Pages a second | Mixed requests a second | How long |
|---|---|---|---|
| Ten times launch traffic | 8 | 20–25 | 10 minutes |
| A boost-day spike (three times that) | 25 | 60–75 | 2 minutes |

**Passes when:** p95 under 1 s for pages and under 500 ms for API calls, with no 5xx [A]. Search's own target is under 300 ms of server time (`12` §2.1).

## Local run, 9 Dec 2026 [O]

The setup:

- one laptop (4 cores) running the load script, the website (`next start`) and the API;
- the API on PHP's built-in server with 4 workers;
- the perf database (SQLite, 60 sample ads);
- search on its database fallback (`SEARCH_ENGINE=null`);
- the rate limiter kept in each request's memory (`CACHE_LIMITER=array`), so nothing was refused as "too many".

**Each request alone** (median of 15):

| Request | Median |
|---|---|
| API: search, by category and place | 92 ms |
| API: search, by words | 83–113 ms |
| API: suggestions | 69–77 ms |
| API: an ad | 74 ms |
| API: `/up` (the framework alone, with the database and cache checks) | 61–67 ms |
| Website: home | 83–109 ms |
| Website: results | 66–73 ms |
| Website: an ad | 46–60 ms |

About 60 ms of every API call is the framework starting up on this machine. OPcache made no difference here. Production caches the configuration and routes (`php artisan optimize`) and runs PHP-FPM; neither was used, so as not to touch the owner's working copy.

**Under load** (45 s per rate):

| Rate | Pages (p50 / p95) | API calls (p50 / p95) | Failures |
|---|---|---|---|
| 5 a second | 140–290 ms / 0.5–0.8 s | 105–145 ms / 0.5–0.8 s | none |
| 10 a second | 2.1–2.6 s / 4.1–6.4 s | 2.9–3.6 s / 4.4–4.5 s | none |
| 20 a second | 3.0–3.3 s / 5.2–6.1 s | about 16 s / 21 s | a third of API calls: connections refused |
| 40 a second | 20–23 s | 22–25 s | most API calls; 539 requests never started |

**What it shows:**

- **This laptop saturates between 5 and 10 requests a second.** One machine runs the load, the website and four PHP workers on four cores. This says nothing about production capacity; staging decides that.
- **Pages fail last.** Even at 40 a second every page answered, slowly, from the website's cache. Direct API calls (search, suggestions, showing a number) failed first. The API is the part to scale.
- **Showing a number answered 404 `no_phone`** in every run: the sample ads take chat only. On staging, use ads with numbers, or the run will not exercise recording a reveal.

**Found while preparing the run: per-address limits would have refused the website itself.** The website's server reads search, ads and categories for every visitor from one address. The search limit (120 a minute, 3,000 a day per address) would have refused the whole site on an ordinary day. Fixed: the website's server sends its key (`X-Site-Key`; `API_WEBSITE_KEY` on the website, `LIMITS_WEBSITE_KEY` on the API) on those reads only, and the API's throttle lets them through. Security review M11 (`docs/marketplace-research/SECURITY-REVIEW-2026-12.md`).

## On staging

1. **Data:** at least 3,000 ads, as at launch, in all three languages, some with phone numbers. Meilisearch indexed (`php artisan search:rebuild`).
2. **The API as in production:** PHP-FPM with OPcache, `php artisan optimize`, Valkey for cache and sessions, `QUEUE_CONNECTION` on Valkey with workers running.
3. **The keys:** `LIMITS_WEBSITE_KEY` on the API and the same value as `API_WEBSITE_KEY` on the website. `TRUSTED_PROXIES` with the website's server and Cloudflare's ranges.
4. **The limits:** one machine sends all the load, so per-address limits would refuse it in seconds. For the test window only, set `CACHE_LIMITER=array` on the API: each request then counts in its own memory, and nothing is refused. Then put it back, and check with one burst that a 429 comes again. Never in production.
5. **Showing a number:** guests need the bot check. Use Turnstile's test keys on staging, or `BOT_CHECK=none` for the window (never in production), and pass `BOT_TOKEN`.
6. **Run from a machine outside the servers**, close to Sri Lanka if possible:

   ```bash
   npm run perf:load -- https://staging.marketeka.lk https://api.staging.marketeka.lk 25 600   # ten times launch
   npm run perf:load -- https://staging.marketeka.lk https://api.staging.marketeka.lk 70 120   # the spike
   ```

   Run each once with the edge cache (Cloudflare) on and once from inside, to the servers directly. The first is what visitors get; the second is what the servers can carry.
7. **Watch while it runs:** CPU and memory per server, database connections and slow queries, Valkey memory, queue length, search index lag (`php artisan search:status`), and `/up`.
8. **Chat** (Reverb) needs a separate test: many open connections, each sending a message every few seconds [NV]. Tools such as k6 can hold WebSockets open; this script cannot.
9. Write the results here, with the date, and mark K-L-02 in the backlog.
