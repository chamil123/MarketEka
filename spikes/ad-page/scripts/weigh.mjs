// Weighs what a phone downloads before the ad page is usable: HTML, CSS,
// JavaScript (gzip, as a CDN would send it), fonts, and images above the fold.
// Usage: node scripts/weigh.mjs http://127.0.0.1:3100/si/ad/<slug>
import { gzipSync } from 'node:zlib';

const url = process.argv[2];
const origin = new URL(url).origin;
const kb = (n) => (n / 1024).toFixed(1);

async function get(u) {
  const r = await fetch(u);
  const b = Buffer.from(await r.arrayBuffer());
  return { status: r.status, type: r.headers.get('content-type') || '', raw: b.length, gz: gzipSync(b, { level: 9 }).length, body: b };
}

const page = await get(url);
const html = page.body.toString('utf8');
// nomodule scripts are skipped by every browser that supports ES modules
const scripts = [...html.matchAll(/<script([^>]*)>/g)].filter((m) => !/nomodule/i.test(m[1])).map((m) => m[1].match(/src="([^"]+)"/)?.[1]).filter(Boolean);
const preloads = [...html.matchAll(/<link[^>]+rel="(?:preload|modulepreload)"[^>]*>/g)].map((m) => m[0]);
const css = [...html.matchAll(/<link[^>]+rel="stylesheet"[^>]+href="([^"]+)"/g)].map((m) => m[1]);
const fonts = preloads.filter((p) => /as="font"/.test(p)).map((p) => p.match(/href="([^"]+)"/)[1]);
const firstImg = html.match(/<img[^>]+src="([^"]+)"/)?.[1];

const rows = [];
let jsGz = 0, cssGz = 0, fontRaw = 0;
for (const s of [...new Set(scripts)]) { const r = await get(origin + s); jsGz += r.gz; rows.push(['js', s, r.raw, r.gz]); }
for (const s of css) { const r = await get(origin + s); cssGz += r.gz; rows.push(['css', s, r.raw, r.gz]); }
for (const s of fonts) { const r = await get(origin + s); fontRaw += r.raw; rows.push(['font', s, r.raw, r.raw]); }
let imgRaw = 0;
if (firstImg) { const r = await get(origin + firstImg); imgRaw = r.raw; rows.push(['img', firstImg, r.raw, r.raw]); }

console.log(`page ${url} -> ${page.status}`);
console.log(`HTML: ${kb(page.raw)} KB raw, ${kb(page.gz)} KB gzip`);
for (const [k, s, raw, gz] of rows) console.log(`  ${k.padEnd(4)} ${kb(raw).padStart(7)} KB raw ${kb(gz).padStart(7)} KB gz  ${s}`);
console.log(`TOTAL JS (gzip): ${kb(jsGz)} KB in ${new Set(scripts).size} files   [budget 150 KB]`);
console.log(`CSS (gzip): ${kb(cssGz)} KB | fonts preloaded: ${fonts.length} (${kb(fontRaw)} KB) | first image: ${kb(imgRaw)} KB  [image budget 250 KB]`);
console.log(`Requests before interactive (html + js + css + fonts + first image): ${1 + new Set(scripts).size + css.length + fonts.length + (firstImg ? 1 : 0)}  [budget 30]`);
console.log(`Readable without JS: title in HTML = ${html.includes('<h1')}, description in HTML = ${/whitespace-pre-line[^>]*>[^<]{40,}/.test(html)}`);
