// Summarises results/lh-<label>-<lang>-<run>.json into a median table.
// Usage: node scripts/summarise.mjs > results/RESULTS.md
import { readdirSync, readFileSync, existsSync } from 'node:fs';

const dir = new URL('../results/', import.meta.url);
const files = readdirSync(dir).filter((f) => /^lh-.+-(en|si|ta)-\d+\.json$/.test(f));
const groups = new Map();
for (const f of files) {
  const [, label, lang] = f.match(/^lh-(.+)-(en|si|ta)-\d+\.json$/);
  const j = JSON.parse(readFileSync(new URL(f, dir), 'utf8'));
  const a = j.audits;
  const net = a['network-requests']?.details?.items || [];
  const bytes = (type) => net.filter((r) => r.resourceType === type).reduce((s, r) => s + (r.transferSize || 0), 0);
  const row = {
    perf: j.categories.performance.score * 100,
    a11y: j.categories.accessibility.score * 100,
    seo: j.categories.seo.score * 100,
    bp: j.categories['best-practices'].score * 100,
    fcp: a['first-contentful-paint'].numericValue,
    lcp: a['largest-contentful-paint'].numericValue,
    tbt: a['total-blocking-time'].numericValue,
    cls: a['cumulative-layout-shift'].numericValue,
    tti: a['interactive'].numericValue,
    js: bytes('Script'), font: bytes('Font'), css: bytes('Stylesheet'), img: bytes('Image'),
    bench: j.environment.benchmarkIndex,
  };
  const k = `${label}|${lang}`;
  if (!groups.has(k)) groups.set(k, []);
  groups.get(k).push(row);
}

const med = (xs) => { const s = [...xs].sort((a, b) => a - b); const m = s.length >> 1; return s.length % 2 ? s[m] : (s[m - 1] + s[m]) / 2; };
const s = (ms) => (ms / 1000).toFixed(1) + ' s';
const kb = (b) => (b / 1024).toFixed(0) + ' KB';

let out = `| Config | Lang | Runs | Perf | LCP | FCP | TBT | CLS | TTI | JS sent | Fonts sent | A11y | SEO | Host CPU score (min–max) |\n|---|---|---|---|---|---|---|---|---|---|---|---|---|---|\n`;
for (const [k, rows] of [...groups].sort()) {
  const [label, lang] = k.split('|');
  const m = (f) => med(rows.map((r) => r[f]));
  const b = rows.map((r) => r.bench);
  out += `| ${label} | ${lang} | ${rows.length} | ${m('perf').toFixed(0)} | ${s(m('lcp'))} | ${s(m('fcp'))} | ${m('tbt').toFixed(0)} ms | ${m('cls').toFixed(3)} | ${s(m('tti'))} | ${kb(m('js'))} | ${kb(m('font'))} | ${m('a11y').toFixed(0)} | ${m('seo').toFixed(0)} | ${Math.min(...b).toFixed(0)}–${Math.max(...b).toFixed(0)} |\n`;
}
console.log(out);

for (const f of readdirSync(dir).filter((f) => f.startsWith('weigh-')).sort()) {
  const t = readFileSync(new URL(f, dir), 'utf8');
  const js = t.match(/TOTAL JS \(gzip\): ([\d.]+) KB/)?.[1];
  const html = t.match(/HTML: [\d.]+ KB raw, ([\d.]+) KB gzip/)?.[1];
  const img = t.match(/first image: ([\d.]+) KB/)?.[1];
  const req = t.match(/Requests before interactive[^:]*: (\d+)/)?.[1];
  console.log(`- ${f.replace(/^weigh-|\.txt$/g, '')}: JS ${js} KB gzip · HTML ${html} KB gzip · first image ${img} KB · ${req} requests`);
}
