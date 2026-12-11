// Search spike runner (K-0-08). Indexes data/ads.json into Meilisearch and
// Typesense in four variants, runs the query set, writes results/.
// Usage: docker compose up -d && node generate.mjs && node run.mjs
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { execSync } from 'node:child_process';
import { foldKey } from './lib/normalize.mjs';
import { CATEGORIES, BRANDS, MODELS, CITIES, MANUAL_SYNONYMS } from './lib/vocab.mjs';
import { QUERIES, SETS, isRelevant } from './queries.mjs';

const MEILI = 'http://127.0.0.1:7700';
const MEILI_KEY = 'spike-master-key-local-only';
const TS = 'http://127.0.0.1:8108';
const TS_KEY = 'spike-api-key-local-only';

// raw      : the seller's text only, as typed
// labels   : raw + category / brand / place / ad-type names in three languages
// fold     : everything passed through the romanised key (one Latin form); query folded too
// fold+syn : fold + the synonym dictionary
const VARIANTS = ['raw', 'labels', 'fold', 'fold+syn'];
const FACETS = ['group', 'category', 'brand', 'model', 'city', 'district', 'ad_type', 'fuel'];

const ads = JSON.parse(readFileSync(new URL('./data/ads.json', import.meta.url), 'utf8'));
const adById = new Map(ads.map((a) => [a.id, a]));

function buildDoc(ad, variant) {
  const labels = [ad.group_labels, ad.category_labels, ad.brand_labels, ad.city_labels, ad.ad_type_labels].flat().join(' ');
  const folded = variant.startsWith('fold');
  const doc = {
    id: ad.id,
    title: folded ? foldKey(ad.title) : ad.title,
    description: folded ? foldKey(ad.description) : ad.description,
    labels: variant === 'raw' ? '' : folded ? foldKey(labels) : labels,
    lang: ad.lang, group: ad.group, category: ad.category, brand: ad.brand, model: ad.model,
    city: ad.city, district: ad.district, ad_type: ad.ad_type, fuel: ad.fuel,
    year: ad.year, price: ad.price, published_at: ad.published_at,
  };
  return doc;
}
const buildQuery = (q, variant) => (variant.startsWith('fold') ? foldKey(q) : q);

// --- synonym groups, in folded form -------------------------------------
function synonymGroups() {
  const groups = MANUAL_SYNONYMS.map((g) => [...g]);
  for (const c of Object.values(CATEGORIES)) groups.push([c.en, c.si, c.ta, ...c.enForms, ...c.siForms, ...c.taForms, ...c.siLatn, ...c.taLatn]);
  for (const b of Object.values(BRANDS)) groups.push([...b]);
  for (const m of MODELS) groups.push([m[3], m[4], m[5]]);
  for (const c of CITIES) groups.push([c[2], c[3], c[4], ...c[5], ...c[6], ...(c[7] ? [c[7]] : [])]);
  return groups
    .map((g) => [...new Set(g.map((t) => foldKey(t).replace(/["]/g, '')).filter((t) => t.length > 1))])
    .filter((g) => g.length > 1);
}

// --- small helpers -------------------------------------------------------
async function http(method, url, headers, body) {
  const res = await fetch(url, { method, headers, body });
  const text = await res.text();
  let json; try { json = JSON.parse(text); } catch { json = text; }
  return { status: res.status, json };
}
const pct = (arr, p) => { const s = [...arr].sort((a, b) => a - b); return s.length ? s[Math.min(s.length - 1, Math.floor((p / 100) * s.length))] : 0; };
const mean = (arr) => (arr.length ? arr.reduce((a, b) => a + b, 0) / arr.length : 0);
const idx = (variant) => 'ads_' + variant.replace('+', '_');

// --- Meilisearch ---------------------------------------------------------
const mh = { Authorization: `Bearer ${MEILI_KEY}`, 'Content-Type': 'application/json' };
async function meiliWait(taskUid) {
  for (;;) {
    const { json } = await http('GET', `${MEILI}/tasks/${taskUid}`, mh);
    if (json.status === 'succeeded') return json;
    if (json.status === 'failed' || json.status === 'canceled') throw new Error('meili task failed: ' + JSON.stringify(json.error));
    await new Promise((r) => setTimeout(r, 100));
  }
}
const meili = {
  name: 'Meilisearch',
  async version() { return (await http('GET', `${MEILI}/version`, mh)).json.pkgVersion; },
  async index(variant, docs, syn) {
    const uid = idx(variant);
    const del = await http('DELETE', `${MEILI}/indexes/${uid}`, mh);
    if (del.json.taskUid !== undefined) await meiliWait(del.json.taskUid).catch(() => {});
    await meiliWait((await http('POST', `${MEILI}/indexes`, mh, JSON.stringify({ uid, primaryKey: 'id' }))).json.taskUid);
    const settings = {
      searchableAttributes: ['title', 'labels', 'description'],
      filterableAttributes: [...FACETS, 'lang', 'year', 'price'],
      sortableAttributes: ['price', 'published_at'],
    };
    // MEILI_TYPO4=1: allow one typo from 4 letters (default is 5) and two from 8 (default 9)
    if (process.env.MEILI_TYPO4) settings.typoTolerance = { minWordSizeForTypos: { oneTypo: 4, twoTypos: 8 } };
    if (syn) {
      settings.synonyms = {};
      for (const g of syn) for (const t of g) settings.synonyms[t] = [...new Set([...(settings.synonyms[t] || []), ...g.filter((x) => x !== t)])];
    }
    await meiliWait((await http('PATCH', `${MEILI}/indexes/${uid}/settings`, mh, JSON.stringify(settings))).json.taskUid);
    const t0 = performance.now();
    await meiliWait((await http('POST', `${MEILI}/indexes/${uid}/documents`, mh, JSON.stringify(docs))).json.taskUid);
    return performance.now() - t0;
  },
  async search(variant, q) {
    const t0 = performance.now();
    const { json } = await http('POST', `${MEILI}/indexes/${idx(variant)}/search`, mh, JSON.stringify({ q, limit: 10, attributesToRetrieve: ['id'] }));
    return { ids: (json.hits || []).map((h) => h.id), total: json.estimatedTotalHits ?? 0, engineMs: json.processingTimeMs ?? 0, wallMs: performance.now() - t0 };
  },
  async facetSearch(variant, q, f) {
    const t0 = performance.now();
    const { json } = await http('POST', `${MEILI}/indexes/${idx(variant)}/search`, mh, JSON.stringify({
      q, limit: 20, attributesToRetrieve: ['id'], facets: FACETS,
      filter: [`group = ${f.group}`, `price >= ${f.min}`, `price <= ${f.max}`, `district = ${f.district}`],
      sort: ['price:asc'],
    }));
    if (json.hits === undefined) throw new Error('meili facet search: ' + JSON.stringify(json));
    return { engineMs: json.processingTimeMs, wallMs: performance.now() - t0, total: json.estimatedTotalHits };
  },
};

// --- Typesense -----------------------------------------------------------
const th = { 'X-TYPESENSE-API-KEY': TS_KEY, 'Content-Type': 'application/json' };
const typesense = {
  name: 'Typesense',
  async version() { return (await http('GET', `${TS}/debug`, th)).json.version; },
  async index(variant, docs, syn) {
    const name = idx(variant);
    await http('DELETE', `${TS}/collections/${name}`, th);
    const schema = {
      name,
      fields: [
        { name: 'title', type: 'string' },
        { name: 'labels', type: 'string' },
        { name: 'description', type: 'string' },
        ...[...FACETS, 'lang'].map((f) => ({ name: f, type: 'string', facet: true })),
        { name: 'year', type: 'int32', facet: true },
        { name: 'price', type: 'int64' },
        { name: 'published_at', type: 'int64' },
      ],
    };
    if (syn) {
      const set = await http('PUT', `${TS}/synonym_sets/${name}`, th, JSON.stringify({ items: syn.map((g, i) => ({ id: `g${i}`, synonyms: g })) }));
      if (set.status >= 300) throw new Error('typesense synonym set: ' + JSON.stringify(set.json));
      schema.synonym_sets = [name];
    }
    const made = await http('POST', `${TS}/collections`, th, JSON.stringify(schema));
    if (made.status >= 300) throw new Error('typesense collection: ' + JSON.stringify(made.json));
    const t0 = performance.now();
    const imp = await http('POST', `${TS}/collections/${name}/documents/import?action=create`, { ...th, 'Content-Type': 'text/plain' }, docs.map((d) => JSON.stringify(d)).join('\n'));
    const ms = performance.now() - t0;
    const lines = String(typeof imp.json === 'string' ? imp.json : JSON.stringify(imp.json)).split('\n');
    const bad = lines.filter((l) => !l.includes('"success":true'));
    if (bad.length) throw new Error(`typesense import: ${bad.length} failed, first: ${bad[0].slice(0, 300)}`);
    return ms;
  },
  async search(variant, q) {
    const p = new URLSearchParams({ q, query_by: 'title,labels,description', query_by_weights: '3,2,1', per_page: '10', include_fields: 'id' });
    const t0 = performance.now();
    const { json } = await http('GET', `${TS}/collections/${idx(variant)}/documents/search?${p}`, th);
    return { ids: (json.hits || []).map((h) => h.document.id), total: json.found ?? 0, engineMs: json.search_time_ms ?? 0, wallMs: performance.now() - t0 };
  },
  async facetSearch(variant, q, f) {
    const p = new URLSearchParams({
      q, query_by: 'title,labels,description', query_by_weights: '3,2,1', per_page: '20', include_fields: 'id',
      facet_by: FACETS.join(','), filter_by: `group:=${f.group} && price:>=${f.min} && price:<=${f.max} && district:=${f.district}`, sort_by: 'price:asc',
    });
    const t0 = performance.now();
    const { json } = await http('GET', `${TS}/collections/${idx(variant)}/documents/search?${p}`, th);
    if (json.hits === undefined) throw new Error('typesense facet search: ' + JSON.stringify(json));
    return { engineMs: json.search_time_ms, wallMs: performance.now() - t0, total: json.found };
  },
};

// --- run -----------------------------------------------------------------
const syn = synonymGroups();
const out = { date: new Date().toISOString(), ads: ads.length, queries: QUERIES.length, synonymGroups: syn.length, engines: {} };
const detail = [];

for (const engine of [meili, typesense]) {
  const e = (out.engines[engine.name] = { version: await engine.version(), variants: {} });
  console.log(`\n== ${engine.name} ${e.version}`);
  for (const variant of VARIANTS) {
    const docs = ads.map((a) => buildDoc(a, variant));
    const indexMs = await engine.index(variant, docs, variant === 'fold+syn' ? syn : null);
    for (const { q } of QUERIES.slice(0, 20)) await engine.search(variant, buildQuery(q, variant)); // warm-up
    const perSet = Object.fromEntries(SETS.map((s) => [s, { p10: [], found: [], langs: [], zero: [] }]));
    const engineMs = [], wallMs = [];
    for (const { set, q, want } of QUERIES) {
      const sent = buildQuery(q, variant);
      let r;
      for (let i = 0; i < 5; i++) { r = await engine.search(variant, sent); engineMs.push(r.engineMs); wallMs.push(r.wallMs); }
      const rel = r.ids.map((id) => adById.get(id)).filter((a) => a && isRelevant(a, want));
      const p10 = rel.length / 10;
      perSet[set].p10.push(p10);
      perSet[set].found.push(rel.length > 0 ? 1 : 0);
      perSet[set].zero.push(r.ids.length === 0 ? 1 : 0);
      perSet[set].langs.push(new Set(rel.map((a) => a.lang)).size);
      detail.push({ engine: engine.name, variant, set, q, sent, hits: r.ids.length, total: r.total, relevantInTop10: rel.length, langs: [...new Set(rel.map((a) => a.lang))].join(' ') });
    }
    // facet + filter + sort latency
    const fEngine = [], fWall = [];
    const fq = ['', 'toyota', 'honda', 'land', 'house', 'samsung', 'bajaj', 'iphone'];
    for (let i = 0; i < 5; i++) for (const q of fq) for (const f of [
      { group: 'vehicles', min: 1000000, max: 9000000, district: 'Colombo' },
      { group: 'property', min: 50000, max: 40000000, district: 'Kandy' },
      { group: 'electronics', min: 30000, max: 300000, district: 'Gampaha' },
    ]) { const r = await engine.facetSearch(variant, buildQuery(q, variant), f); fEngine.push(r.engineMs); fWall.push(r.wallMs); }

    const sets = {};
    for (const s of SETS) sets[s] = { n: perSet[s].p10.length, p10: mean(perSet[s].p10), found: mean(perSet[s].found), zero: mean(perSet[s].zero), langs: mean(perSet[s].langs) };
    const all = Object.values(perSet);
    e.variants[variant] = {
      indexMs: Math.round(indexMs), sets,
      overall: { p10: mean(all.flatMap((x) => x.p10)), found: mean(all.flatMap((x) => x.found)), zero: mean(all.flatMap((x) => x.zero)), langs: mean(all.flatMap((x) => x.langs)) },
      search: { engineP50: pct(engineMs, 50), engineP95: pct(engineMs, 95), wallP50: +pct(wallMs, 50).toFixed(1), wallP95: +pct(wallMs, 95).toFixed(1) },
      facet: { engineP50: pct(fEngine, 50), engineP95: pct(fEngine, 95), wallP50: +pct(fWall, 50).toFixed(1), wallP95: +pct(fWall, 95).toFixed(1) },
    };
    const v = e.variants[variant];
    console.log(`${variant.padEnd(9)} index ${String(v.indexMs).padStart(6)} ms | P@10 ${(v.overall.p10 * 100).toFixed(0).padStart(3)}% | found ${(v.overall.found * 100).toFixed(0).padStart(3)}% | search p95 ${v.search.wallP95} ms | facet p95 ${v.facet.wallP95} ms`);
  }
}

try {
  out.memory = execSync('docker stats --no-stream --format "{{.Name}}|{{.MemUsage}}" kshanika-spike-meili kshanika-spike-typesense', { encoding: 'utf8' }).trim().split('\n');
} catch (err) { out.memory = ['unavailable: ' + err.message]; }

// --- report --------------------------------------------------------------
const pc = (x) => (x * 100).toFixed(0) + '%';
let md = `# Search spike results (K-0-08)\n\nGenerated by run.mjs on ${out.date}. ${out.ads} synthetic ads, ${out.queries} queries, ${out.synonymGroups} synonym groups.\n\n`;
md += `Variants: **raw** = seller's text only; **labels** = raw + category, brand, place and ad-type names in three languages; **fold** = all text and the query passed through the romanised key; **fold+syn** = fold + synonym dictionary.\n\n`;
md += `**found** = share of queries with at least one relevant ad in the top 10. **P@10** = share of the top 10 that is relevant. **langs** = average number of writing styles (of 5) among the relevant top-10 ads.\n\n`;
for (const [name, e] of Object.entries(out.engines)) {
  md += `## ${name} ${e.version}\n\n### Found (at least one relevant ad in the top 10)\n\n| Query set | n | ${VARIANTS.join(' | ')} |\n|---|---|${VARIANTS.map(() => '---').join('|')}|\n`;
  for (const s of SETS) md += `| ${s} | ${e.variants.raw.sets[s].n} | ${VARIANTS.map((v) => pc(e.variants[v].sets[s].found)).join(' | ')} |\n`;
  md += `| **all** | ${out.queries} | ${VARIANTS.map((v) => '**' + pc(e.variants[v].overall.found) + '**').join(' | ')} |\n\n`;
  md += `### P@10\n\n| Query set | ${VARIANTS.join(' | ')} |\n|---|${VARIANTS.map(() => '---').join('|')}|\n`;
  for (const s of SETS) md += `| ${s} | ${VARIANTS.map((v) => pc(e.variants[v].sets[s].p10)).join(' | ')} |\n`;
  md += `| **all** | ${VARIANTS.map((v) => '**' + pc(e.variants[v].overall.p10) + '**').join(' | ')} |\n\n`;
  md += `### Speed (5,000 ads, one machine, local Docker)\n\n| Variant | Index time | Search p50 / p95 (engine ms) | Search p50 / p95 (wall ms) | Facet+filter+sort p50 / p95 (wall ms) | langs |\n|---|---|---|---|---|---|\n`;
  for (const v of VARIANTS) { const x = e.variants[v]; md += `| ${v} | ${x.indexMs} ms | ${x.search.engineP50} / ${x.search.engineP95} | ${x.search.wallP50} / ${x.search.wallP95} | ${x.facet.wallP50} / ${x.facet.wallP95} | ${x.overall.langs.toFixed(1)} |\n`; }
  md += '\n';
}
md += `## Memory after indexing all four variants\n\n${out.memory.map((m) => '- ' + m).join('\n')}\n`;

mkdirSync(new URL('./results/', import.meta.url), { recursive: true });
writeFileSync(new URL('./results/results.json', import.meta.url), JSON.stringify(out, null, 2));
writeFileSync(new URL('./results/RESULTS.md', import.meta.url), md);
const esc = (v) => '"' + String(v).replace(/"/g, '""') + '"';
writeFileSync(new URL('./results/queries.csv', import.meta.url), '﻿' + ['engine,variant,set,query,sent,hits,total,relevantInTop10,langs', ...detail.map((d) => [d.engine, d.variant, d.set, d.q, d.sent, d.hits, d.total, d.relevantInTop10, d.langs].map(esc).join(','))].join('\n'));
console.log('\nwrote results/RESULTS.md, results/results.json, results/queries.csv');
