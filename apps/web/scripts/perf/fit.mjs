// Checks that pages fit a small phone (360 px wide, `09` §7 item 5): nothing sticks out past the
// screen's right edge, and no button, link, label or heading has its text cut or spilling out.
// Run it in all three languages: Sinhala and Tamil words are longer than English ones.
// Needs Chrome (CHROME_PATH) and the site running.
//
// Usage: node scripts/perf/fit.mjs <site> <path> ...
//   e.g. node scripts/perf/fit.mjs http://localhost:3000 /si /ta/ads/kandy /en/pricing
// Member pages (posting, My ads, messages): sign in on the site in Chrome, copy the value of the
// API's session cookie from the developer tools, and pass it as SESSION_COOKIE (the cookie's name
// is SESSION_COOKIE_NAME, default marketeka_session). The site must be one the API accepts a
// session from (SANCTUM_STATEFUL_DOMAINS), usually http://localhost:3000.
// Prints each page's result; exits 1 when a page does not fit.
import { spawn } from "node:child_process";
import { mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";

const [site, ...paths] = process.argv.slice(2);
if (!site || paths.length === 0) {
  console.error("usage: fit.mjs <site> <path> ...");
  process.exit(2);
}
const chrome = process.env.CHROME_PATH ?? "C:/Program Files/Google/Chrome/Application/chrome.exe";
const port = Number(process.env.DEBUG_PORT ?? 9335);
const profile = mkdtempSync(join(process.env.FIT_TMP ?? tmpdir(), "fit-"));
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const browser = spawn(
  chrome,
  ["--headless=new", `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, "--no-first-run", "--no-default-browser-check", "--disable-extensions", "about:blank"],
  { stdio: "ignore" },
);

let target;
for (let i = 0; i < 50 && !target; i++) {
  await sleep(300);
  try {
    const list = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
    target = list.find((t) => t.type === "page");
  } catch {
    // Chrome is still starting.
  }
}
if (!target) {
  console.error(`Chrome did not start (CHROME_PATH=${chrome})`);
  browser.kill();
  process.exit(2);
}

const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve) => ws.addEventListener("open", resolve, { once: true }));
let lastId = 0;
const pending = new Map();
const waiting = [];
ws.addEventListener("message", (event) => {
  const message = JSON.parse(event.data);
  if (message.id && pending.has(message.id)) {
    pending.get(message.id)(message);
    pending.delete(message.id);
  } else if (message.method) {
    for (const w of [...waiting]) {
      if (w.method === message.method) {
        waiting.splice(waiting.indexOf(w), 1);
        w.resolve(message);
      }
    }
  }
});
const send = (method, params = {}) =>
  new Promise((resolve) => {
    const id = ++lastId;
    pending.set(id, resolve);
    ws.send(JSON.stringify({ id, method, params }));
  });
const next = (method, ms = 30000) =>
  new Promise((resolve) => {
    waiting.push({ method, resolve });
    setTimeout(() => resolve(null), ms);
  });

await send("Page.enable");
await send("Emulation.setDeviceMetricsOverride", { width: 360, height: 780, deviceScaleFactor: 2, mobile: true });
if (process.env.SESSION_COOKIE) {
  await send("Network.setCookie", {
    name: process.env.SESSION_COOKIE_NAME ?? "marketeka_session",
    value: process.env.SESSION_COOKIE,
    domain: new URL(site).hostname,
    path: "/",
    httpOnly: true,
  });
}

// Runs in the page. Skips what is hidden from everyone (aria-hidden decoration, screen-reader
// text), what sits in a box that scrolls or clips on purpose (a row of chips), and text that is
// cut on purpose with an ellipsis (`truncate`, `line-clamp-*`).
const probe = `(() => {
  // The phone's screen, not the page: a phone browser widens the page to fit content that is too wide.
  const width = screen.width;
  const found = [];
  const name = (el) => {
    const text = (el.innerText || el.getAttribute("aria-label") || "").trim().replace(/\\s+/g, " ").slice(0, 60);
    return el.tagName.toLowerCase() + (text ? ' "' + text + '"' : "");
  };
  const inScroller = (el) => {
    for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      if (/(auto|scroll|hidden|clip)/.test(getComputedStyle(p).overflowX)) return true;
    }
    return false;
  };
  const hidden = (el) => el.closest('[aria-hidden="true"], .sr-only') !== null || getComputedStyle(el).visibility === "hidden";
  if (document.documentElement.scrollWidth > width + 1) found.push("the page scrolls sideways: " + document.documentElement.scrollWidth + " px");
  for (const el of document.body.querySelectorAll("*")) {
    if (hidden(el)) continue;
    const box = el.getBoundingClientRect();
    if (box.width === 0 || box.height === 0) continue;
    if (box.right > width + 1 && !inScroller(el)) found.push("past the edge by " + Math.round(box.right - width) + " px: " + name(el));
  }
  for (const el of document.body.querySelectorAll("button, a, label, h1, h2, h3, [role=button], [role=tab], select")) {
    if (hidden(el) || el.closest(".truncate, [class*=line-clamp]")) continue;
    const style = getComputedStyle(el);
    if (el.clientWidth === 0) continue;
    if (el.scrollWidth > el.clientWidth + 1 && /(hidden|clip)/.test(style.overflowX)) found.push("text cut: " + name(el));
    else if (el.scrollWidth > el.clientWidth + 2 && style.overflowX === "visible" && style.display !== "inline") found.push("text spills " + (el.scrollWidth - el.clientWidth) + " px: " + name(el));
  }
  // A page that did not draw (an error, or the development server's error screen) is not a pass.
  if (!document.querySelector("header[data-topbar]") || !document.querySelector("main")) found.unshift("the page did not draw: no top bar or main part (an error?)");
  return { at: location.pathname, issues: [...new Set(found)].slice(0, 25) };
})()`;

let failed = 0;
for (const path of paths) {
  const loaded = next("Page.loadEventFired");
  await send("Page.navigate", { url: new URL(path, site).toString() });
  await loaded;
  await sleep(800);
  const result = (await send("Runtime.evaluate", { expression: probe, returnByValue: true })).result?.result?.value;
  if (!result) {
    console.log(`${path}: could not be checked`);
    failed++;
    continue;
  }
  const moved = result.at !== new URL(path, site).pathname ? ` (went to ${result.at})` : "";
  console.log(`${path}${moved}: ${result.issues.length === 0 ? "fits" : `${result.issues.length} problem(s)`}`);
  for (const issue of result.issues) console.log(`  ${issue}`);
  if (result.issues.length > 0) failed++;
}

await Promise.race([send("Browser.close"), sleep(3000)]);
ws.close();
browser.kill();
await sleep(500);
rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 300 });
process.exit(failed > 0 ? 1 : 0);
