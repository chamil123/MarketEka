// Load test (K-L-02, 12 "ten times the expected launch traffic"): an open model. Requests start at
// a fixed rate whatever the answers' speed, as visitors do, over a mix of what visitors do, for a
// fixed time. It reports, per kind, how many started and answered, the errors, and the times
// (median, 95th and 99th percentile). Nothing to install: Node 22's fetch.
//
// Usage: node scripts/perf/load.mjs <site> <api> [rate per second = 10] [seconds = 60]
//   e.g. node scripts/perf/load.mjs https://staging.marketeka.lk https://api.staging.marketeka.lk 30 600
//
// The mix [A] (weights, MIX='{"ad":40,...}' to change it):
//   home 10, results 30, ad 35        website pages, rendered by the website from the API
//   search 10, suggest 10             the API, as the browser calls it (filters, typing in the box)
//   reveal 5                          showing a seller's number: a write (needs BOT_CHECK=none, or a test key)
// Chat is not here: it runs over the live connection (Reverb) and needs its own test [NV].
//
// Per-address limits (config/limits.php) refuse one machine's traffic within seconds: run it from
// an address the limits do not count, or against an API with the limits raised (see perf/LOAD.md).
// A 429 is counted apart from errors, so a run that only measured the limits shows it. Other 4xx
// answers are "refused" (a reveal on an ad without a number answers 404): timed, but not ok.
//
// The ads and places come from the API itself (GET /api/v1/search), so it runs against any data.

const [site, api, rateArg = "10", secondsArg = "60"] = process.argv.slice(2);
if (!site || !api) {
  console.error("Usage: node scripts/perf/load.mjs <site> <api> [rate per second] [seconds]");
  process.exit(2);
}
const rate = Number(rateArg);
const seconds = Number(secondsArg);
const maxInFlight = Number(process.env.MAX_IN_FLIGHT ?? 500);
const timeoutMs = Number(process.env.TIMEOUT_MS ?? 30_000);
const langs = ["en", "si", "ta"];
const mix = JSON.parse(process.env.MIX ?? '{"home":10,"results":30,"ad":35,"search":10,"suggest":10,"reveal":5}');

const pick = (list) => list[Math.floor(Math.random() * list.length)];
const apiUrl = (path) => `${api.replace(/\/$/, "")}/api/v1${path}`;
const siteUrl = (path) => `${site.replace(/\/$/, "")}${path}`;

// What there is to visit, from the API.
async function inventory() {
  const response = await fetch(apiUrl("/search?sort=newest"), { headers: { Accept: "application/json" } });
  if (!response.ok) throw new Error(`GET /search answered ${response.status}`);
  const { data } = await response.json();
  const ads = data.ads.map((ad) => ({ id: ad.id, slug: ad.slug }));
  const categories = (data.categories ?? []).map((c) => c.slug).filter(Boolean);
  const places = (data.places ?? []).map((p) => p.slug).filter(Boolean);
  if (ads.length === 0) throw new Error("The API lists no ads: nothing to visit");

  return { ads, categories: categories.length ? categories : ["vehicles"], places: places.length ? ["sri-lanka", ...places] : ["sri-lanka"] };
}

const WORDS = ["toyota", "axio", "house", "kandy", "phone", "land", "bike", "car", "ගෙ", "වාහන", "வீடு", "கார்"];

function requestFor(kind, stock) {
  const lang = pick(langs);
  const ad = pick(stock.ads);
  switch (kind) {
    case "home":
      return { url: siteUrl(`/${lang}`) };
    case "results":
      return { url: siteUrl(`/${lang}/ads/${pick(stock.places)}/${pick(stock.categories)}`) };
    case "ad":
      return { url: siteUrl(`/${lang}/ad/${ad.slug}-${ad.id}`) };
    case "search":
      return { url: apiUrl(`/search?category=${pick(stock.categories)}&location=${pick(stock.places)}&page=${1 + Math.floor(Math.random() * 2)}`), headers: { Accept: "application/json", "X-Locale": lang } };
    case "suggest":
      return { url: apiUrl(`/search/suggest?q=${encodeURIComponent(pick(WORDS))}`), headers: { Accept: "application/json", "X-Locale": lang } };
    case "reveal":
      return {
        url: apiUrl(`/ads/${ad.id}/contact`),
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json", "X-Locale": lang },
        body: JSON.stringify({ kind: "phone", bot_token: process.env.BOT_TOKEN ?? "load-test" }),
      };
    default:
      throw new Error(`Unknown kind ${kind}`);
  }
}

function chooser() {
  const entries = Object.entries(mix).filter(([, weight]) => weight > 0);
  const total = entries.reduce((sum, [, weight]) => sum + weight, 0);
  return () => {
    let roll = Math.random() * total;
    for (const [kind, weight] of entries) {
      roll -= weight;
      if (roll < 0) return kind;
    }
    return entries[entries.length - 1][0];
  };
}

const percentile = (sorted, p) => (sorted.length ? sorted[Math.min(sorted.length - 1, Math.floor((p / 100) * sorted.length))] : null);

async function main() {
  const stock = await inventory();
  const choose = chooser();
  const stats = {};
  const stat = (kind) => (stats[kind] ??= { started: 0, ok: 0, refused: 0, limited: 0, errors: 0, codes: {}, times: [] });
  let inFlight = 0;
  let dropped = 0;
  const pending = new Set();

  const fire = () => {
    const kind = choose();
    const s = stat(kind);
    if (inFlight >= maxInFlight) {
      dropped++;
      return;
    }
    const { url, method = "GET", headers = {}, body } = requestFor(kind, stock);
    s.started++;
    inFlight++;
    const began = performance.now();
    const job = fetch(url, { method, headers: { "User-Agent": "marketeka-load-test", ...headers }, body, redirect: "manual", signal: AbortSignal.timeout(timeoutMs) })
      .then(async (response) => {
        await response.arrayBuffer();
        const ms = performance.now() - began;
        s.codes[response.status] = (s.codes[response.status] ?? 0) + 1;
        if (response.status === 429) s.limited++;
        else if (response.status >= 500 || response.status === 0) s.errors++;
        else {
          if (response.status >= 400) s.refused++;
          else s.ok++;
          s.times.push(ms);
        }
      })
      .catch((error) => {
        s.errors++;
        const code = error?.name === "TimeoutError" ? "timeout" : "network";
        s.codes[code] = (s.codes[code] ?? 0) + 1;
      })
      .finally(() => {
        inFlight--;
        pending.delete(job);
      });
    pending.add(job);
  };

  console.error(`Load: ${rate}/s for ${seconds} s on ${site} and ${api}; ${stock.ads.length} ads, mix ${JSON.stringify(mix)}`);
  const started = performance.now();
  const total = Math.round(rate * seconds);
  for (let i = 0; i < total; i++) {
    const due = started + (i * 1000) / rate;
    const wait = due - performance.now();
    if (wait > 0) await new Promise((resolve) => setTimeout(resolve, wait));
    fire();
  }
  await Promise.allSettled([...pending]);
  const elapsed = (performance.now() - started) / 1000;

  const report = { site, api, rate, seconds, elapsed: Math.round(elapsed), dropped, kinds: {} };
  for (const [kind, s] of Object.entries(stats)) {
    const sorted = s.times.sort((a, b) => a - b);
    report.kinds[kind] = {
      started: s.started,
      ok: s.ok,
      refused: s.refused,
      limited: s.limited,
      errors: s.errors,
      codes: s.codes,
      p50: Math.round(percentile(sorted, 50) ?? 0),
      p95: Math.round(percentile(sorted, 95) ?? 0),
      p99: Math.round(percentile(sorted, 99) ?? 0),
    };
  }
  console.log(JSON.stringify(report, null, 1));
  for (const [kind, k] of Object.entries(report.kinds)) {
    console.error(`${kind.padEnd(8)} ${String(k.ok).padStart(6)} ok  ${String(k.refused).padStart(5)} refused  ${String(k.limited).padStart(5)} limited  ${String(k.errors).padStart(5)} errors   p50 ${k.p50} ms  p95 ${k.p95} ms  p99 ${k.p99} ms`);
  }
  if (dropped) console.error(`${dropped} not started: more than ${maxInFlight} waiting at once`);
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
