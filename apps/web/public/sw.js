/*
 * Marketeka's service worker.
 *
 * Alerts (K-4-13): it shows the alerts the API pushes (web push, NTF-02) and, when one is tapped,
 * opens its page: in a tab of ours already showing it, or in a new one. Only pages of this site:
 * a message that names anything else opens the home page. In the member's quiet hours the API
 * marks a message silent: no sound or vibration (K-4-14).
 *
 * The installable web app (K-4-23, PLT-01; 12 §2.3 "ad pages viewed recently open offline"):
 *   - the offline page of each language, with its styles and scripts, is kept when it installs;
 *   - the home page and the last 30 ad pages opened are kept as they were last seen, and shown when
 *     the network does not answer; other pages then show the offline page of their language;
 *   - the site's own static files (/_next/static, named by their content) are kept once fetched.
 * Pages always come from the network first: a kept copy is only for when there is none. Nothing a
 * member sees of their own (account, messages, posting) is ever kept: only public pages are. Nothing
 * from the API, no photos (the browser's own cache keeps them), nothing but GET.
 */

const VERSION = "v1";
const SHELL = `marketeka-shell-${VERSION}`;
const PAGES = `marketeka-pages-${VERSION}`;
const STATIC = `marketeka-static-${VERSION}`;
const CURRENT = [SHELL, PAGES, STATIC];
const LOCALES = ["en", "si", "ta"];
const MAX_PAGES = 30;
const MAX_STATIC = 200;

/** The pages kept for offline use: a language's home page, and ad pages. */
const KEPT = [/^\/(en|si|ta)\/?$/, /^\/(en|si|ta)\/ad\/[^/]+$/];

self.addEventListener("install", (event) => {
  event.waitUntil(keepShell().finally(() => self.skipWaiting()));
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((names) => Promise.all(names.filter((name) => name.startsWith("marketeka-") && !CURRENT.includes(name)).map((name) => caches.delete(name))))
      .then(() => self.clients.claim()),
  );
});

self.addEventListener("fetch", (event) => {
  const request = event.request;
  if (request.method !== "GET") return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (url.pathname.startsWith("/_next/static/")) {
    event.respondWith(staticFile(request));
  } else if (request.mode === "navigate") {
    event.respondWith(page(request, url));
  }
});

/** A page: from the network, kept if it is one we keep; offline, the kept copy or the offline page. */
async function page(request, url) {
  const key = url.pathname;
  try {
    const response = await fetch(request);
    if (isKept(key)) {
      const cache = await caches.open(PAGES);
      if (response.ok && response.type === "basic" && (response.headers.get("Content-Type") || "").includes("text/html")) {
        // Newest last: the oldest go first when there are too many.
        await cache.delete(key);
        await cache.put(key, response.clone());
        await trim(PAGES, MAX_PAGES);
      } else if (response.status === 404 || response.status === 410) {
        // An ad no longer on the site is not shown from the device either.
        await cache.delete(key);
      }
    }
    return response;
  } catch {
    const kept = isKept(key) ? await caches.match(key, { cacheName: PAGES }) : undefined;
    if (kept) return kept;
    const first = key.split("/")[1];
    const lang = LOCALES.includes(first) ? first : "en";
    return (await caches.match(`/${lang}/offline`, { cacheName: SHELL })) || Response.error();
  }
}

/** A static file of the site: named by its content, so a kept copy is always right. */
async function staticFile(request) {
  const kept = await caches.match(request, { cacheName: STATIC });
  if (kept) return kept;
  const response = await fetch(request);
  if (response.ok && response.type === "basic") {
    const cache = await caches.open(STATIC);
    await cache.put(request, response.clone());
    await trim(STATIC, MAX_STATIC);
  }
  return response;
}

/** The offline page of each language, with the static files it needs. A failure keeps the rest. */
async function keepShell() {
  const shell = await caches.open(SHELL);
  const statics = await caches.open(STATIC);
  await Promise.all(
    LOCALES.map(async (lang) => {
      try {
        const response = await fetch(new Request(new URL(`/${lang}/offline`, self.location.origin).href, { cache: "reload" }));
        if (!response.ok) return;
        await shell.put(`/${lang}/offline`, response.clone());
        const html = await response.text();
        const files = [...new Set(html.match(/\/_next\/static\/[^"'\s)\\]+/g) || [])];
        await Promise.all(files.map((file) => statics.add(file).catch(() => undefined)));
      } catch {
        // Offline while installing, or the page is missing: the next visit installs it again.
      }
    }),
  );
}

function isKept(path) {
  return KEPT.some((pattern) => pattern.test(path));
}

/** Keeps the newest `max` entries of a cache. */
async function trim(name, max) {
  const cache = await caches.open(name);
  const keys = await cache.keys();
  await Promise.all(keys.slice(0, Math.max(0, keys.length - max)).map((key) => cache.delete(key)));
}

self.addEventListener("push", (event) => {
  let message = null;
  try {
    message = event.data ? event.data.json() : null;
  } catch {
    message = null;
  }
  if (!message || typeof message.title !== "string") return;

  event.waitUntil(
    self.registration.showNotification(message.title, {
      body: typeof message.body === "string" ? message.body : "",
      tag: typeof message.tag === "string" ? message.tag : undefined,
      lang: typeof message.lang === "string" ? message.lang : undefined,
      silent: message.silent === true,
      icon: "/icons/icon-192.png",
      data: { url: ourPage(message.url) },
    }),
  );
});

self.addEventListener("notificationclick", (event) => {
  event.notification.close();
  const url = ourPage(event.notification.data && event.notification.data.url);

  event.waitUntil(
    self.clients.matchAll({ type: "window", includeUncontrolled: true }).then((tabs) => {
      const open = tabs.find((tab) => tab.url === url);
      return open ? open.focus() : self.clients.openWindow(url);
    }),
  );
});

/**
 * The address of a page on this site, from its path ("/si/messages/01J…") or its address here;
 * the home page for anything else.
 */
function ourPage(value) {
  const origin = self.location.origin;
  const home = new URL("/", origin).href;
  if (typeof value !== "string" || value.startsWith("//") || value.includes("\\")) return home;
  if (!value.startsWith("/") && !value.startsWith(origin + "/")) return home;
  const url = new URL(value, origin);
  return url.origin === origin ? url.href : home;
}
