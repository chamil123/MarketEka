// Lighthouse lab runs of the public pages (K-3-19, gate G1): mobile profile (simulated slow 4G,
// CPU slowed 4×), RUNS times each, medians of LCP, FCP, TBT, CLS and the score. Needs Chrome
// (CHROME_PATH) and the site running.
//
// Usage: RUNS=3 node scripts/perf/lab.mjs <site> <label>=<path> ...
// Reports go to perf/lab/<label>-<run>.json (not committed); the medians are printed as JSON.
import { execFileSync } from "node:child_process";
import { mkdirSync, readFileSync } from "node:fs";

const [site, ...pages] = process.argv.slice(2);
const runs = Number(process.env.RUNS ?? 3);
const chrome = process.env.CHROME_PATH ?? "C:/Program Files/Google/Chrome/Application/chrome.exe";
mkdirSync("perf/lab", { recursive: true });

const median = (values) => {
  const sorted = [...values].sort((a, b) => a - b);
  return sorted[Math.floor(sorted.length / 2)];
};

const out = [];
for (const spec of pages) {
  const [label, path] = spec.split("=");
  const reports = [];
  for (let run = 1; run <= runs; run++) {
    const file = `perf/lab/${label}-${run}.json`;
    execFileSync(
      process.platform === "win32" ? "npx.cmd" : "npx",
      ["--yes", "lighthouse@13.6.0", new URL(path, site).toString(), "--quiet", "--chrome-flags=--headless=new", "--only-categories=performance,accessibility,seo", "--output=json", `--output-path=${file}`],
      { stdio: "ignore", env: { ...process.env, CHROME_PATH: chrome }, shell: process.platform === "win32" },
    );
    reports.push(JSON.parse(readFileSync(file, "utf8")));
  }
  const audit = (r, id) => r.audits[id]?.numericValue ?? NaN;
  out.push({
    label,
    path,
    score: median(reports.map((r) => Math.round((r.categories.performance.score ?? 0) * 100))),
    lcpMs: Math.round(median(reports.map((r) => audit(r, "largest-contentful-paint")))),
    fcpMs: Math.round(median(reports.map((r) => audit(r, "first-contentful-paint")))),
    tbtMs: Math.round(median(reports.map((r) => audit(r, "total-blocking-time")))),
    cls: Math.round(median(reports.map((r) => audit(r, "cumulative-layout-shift"))) * 1000) / 1000,
    lcpElement: reports[0].audits["largest-contentful-paint-element"]?.details?.items?.[0]?.items?.[0]?.node?.nodeLabel ?? null,
    accessibility: median(reports.map((r) => Math.round((r.categories.accessibility.score ?? 0) * 100))),
    seo: median(reports.map((r) => Math.round((r.categories.seo.score ?? 0) * 100))),
  });
  console.error(`${label}: done`);
}
console.log(JSON.stringify(out, null, 1));
