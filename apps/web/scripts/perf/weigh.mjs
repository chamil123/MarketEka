// Weighs what a phone downloads before a public page is usable, and checks it against the budgets
// (12 §2.2; K-3-19): the HTML, its JavaScript and CSS compressed as a CDN sends them (gzip), fonts,
// and the images above the fold, chosen from each srcset as the reference phone would.
//
// Usage: node scripts/perf/weigh.mjs <site> <kind>=<path> ...
//   e.g. node scripts/perf/weigh.mjs http://127.0.0.1:3107 home=/si results=/en/ads/sri-lanka/cars ad=/ta/ad/<slug>-<id>
// Prints a table and a JSON line; exits 1 when a page is over a budget.
import { gzipSync } from "node:zlib";
import { BUDGETS, PHONES } from "./budgets.mjs";

const [site, ...pages] = process.argv.slice(2);
if (!site || pages.length === 0) {
  console.error("usage: weigh.mjs <site> <kind>=<path> ...");
  process.exit(2);
}

const kb = (n) => Math.round((n / 1024) * 10) / 10;
const attr = (tag, name) => tag.match(new RegExp(`\\s${name}="([^"]*)"`, "i"))?.[1]?.replaceAll("&amp;", "&") ?? null;

async function get(url) {
  const response = await fetch(url);
  const body = Buffer.from(await response.arrayBuffer());
  return { status: response.status, raw: body.length, gz: gzipSync(body, { level: 9 }).length, body };
}

/** The file a browser takes from a srcset: the smallest wide enough for the slot, else the widest. */
function pick(img, phone) {
  const srcset = attr(img, "srcset");
  if (!srcset) return attr(img, "src");
  const candidates = srcset
    .split(",")
    .map((part) => part.trim().split(/\s+/))
    .map(([url, w]) => ({ url, width: Number.parseInt(w, 10) }))
    .filter((c) => c.url && Number.isFinite(c.width))
    .sort((a, b) => a.width - b.width);
  // The pages' photos are as wide as the screen on a phone (`sizes`: 100vw below 48rem).
  const needed = phone.width * phone.dpr;
  return (candidates.find((c) => c.width >= needed) ?? candidates.at(-1))?.url ?? attr(img, "src");
}

const results = [];
for (const spec of pages) {
  const [kind, path] = spec.split("=");
  const budget = BUDGETS[kind];
  if (!budget) throw new Error(`unknown kind ${kind}: ${Object.keys(BUDGETS).join(", ")}`);
  const url = new URL(path, site).toString();
  const page = await get(url);
  const html = page.body.toString("utf8");

  // Scripts the page loads (not the nomodule polyfill, which only old browsers fetch).
  const scripts = [...new Set([...html.matchAll(/<script\b([^>]*)>/gi)].filter((m) => !/nomodule/i.test(m[1])).map((m) => attr(m[0], "src")).filter(Boolean))];
  const css = [...new Set([...html.matchAll(/<link\b[^>]*rel="stylesheet"[^>]*>/gi)].map((m) => attr(m[0], "href")).filter(Boolean))];
  const fonts = [...new Set([...html.matchAll(/<link\b[^>]*as="font"[^>]*>/gi)].map((m) => attr(m[0], "href")).filter(Boolean))];
  // Above the fold: the images the page does not leave to lazy loading.
  const images = [...html.matchAll(/<img\b[^>]*>/gi)].map((m) => m[0]).filter((img) => !/loading="lazy"/i.test(img));

  let js = 0;
  for (const s of scripts) js += (await get(new URL(s, url))).gz;
  let cssGz = 0;
  for (const s of css) cssGz += (await get(new URL(s, url))).gz;
  let fontBytes = 0;
  for (const f of fonts) fontBytes += (await get(new URL(f, url))).raw;
  const imageBytes = {};
  for (const phone of PHONES) {
    imageBytes[phone.name] = 0;
    for (const img of images) {
      const src = pick(img, phone);
      if (src) imageBytes[phone.name] += (await get(new URL(src, url))).raw;
    }
  }
  const requests = 1 + scripts.length + css.length + fonts.length + images.length;

  const row = {
    kind,
    path,
    status: page.status,
    htmlKb: kb(page.gz),
    jsKb: kb(js),
    jsFiles: scripts.length,
    cssKb: kb(cssGz),
    fonts: fonts.length,
    imagesKb: kb(imageBytes.reference),
    imagesSharpKb: kb(imageBytes.sharp),
    images: images.length,
    requests,
    readable: /<h1[\s>]/i.test(html),
  };
  row.over = [
    row.jsKb > budget.jsKb && `JavaScript ${row.jsKb} KB > ${budget.jsKb} KB`,
    row.imagesKb > budget.imagesKb && `images ${row.imagesKb} KB > ${budget.imagesKb} KB`,
    row.requests > budget.requests && `requests ${row.requests} > ${budget.requests}`,
    page.status !== 200 && `status ${page.status}`,
    !row.readable && "no heading in the HTML",
  ].filter(Boolean);
  results.push(row);
}

console.log("kind     JS (gz)        images (ref / sharp)   requests  HTML  CSS   path");
for (const r of results) {
  const b = BUDGETS[r.kind];
  console.log(
    `${r.kind.padEnd(8)} ${`${r.jsKb}/${b.jsKb} KB`.padEnd(14)} ${`${r.imagesKb} / ${r.imagesSharpKb}/${b.imagesKb} KB`.padEnd(22)} ${`${r.requests}/${b.requests}`.padEnd(9)} ${String(r.htmlKb).padEnd(5)} ${String(r.cssKb).padEnd(5)} ${r.path}${r.over.length ? `  OVER: ${r.over.join("; ")}` : ""}`,
  );
}
console.log(JSON.stringify(results));
process.exit(results.some((r) => r.over.length > 0) ? 1 : 0);
