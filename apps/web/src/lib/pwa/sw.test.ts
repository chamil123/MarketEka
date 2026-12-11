import { readFileSync } from "node:fs";
import { describe, expect, it, vi } from "vitest";

/**
 * The service worker's offline part (K-4-23, public/sw.js): the network first; the home page and
 * the last ad pages kept for when there is none; the offline page of the language otherwise. Run
 * against a fake browser: its caches, its fetch and its events.
 */
type Fake = { ok: boolean; status: number; type: string; headers: Headers; body: string; clone: () => Fake; text: () => Promise<string> };

function answer(body: string, status = 200, type = "text/html; charset=utf-8"): Fake {
  const response: Fake = {
    ok: status >= 200 && status < 300,
    status,
    type: "basic",
    headers: new Headers({ "Content-Type": type }),
    body,
    clone: () => answer(body, status, type),
    text: async () => body,
  };
  return response;
}

function fakeCaches() {
  const stores = new Map<string, Map<string, Fake>>();
  const key = (request: string | Request) => (typeof request === "string" ? request : new URL(request.url).pathname);
  const open = async (name: string) => {
    if (!stores.has(name)) stores.set(name, new Map());
    const store = stores.get(name)!;
    return {
      put: async (request: string | Request, response: Fake) => void store.set(key(request), response),
      match: async (request: string | Request) => store.get(key(request)),
      delete: async (request: string | Request) => store.delete(key(request)),
      keys: async () => [...store.keys()].map((path) => new Request(`https://marketeka.com${path}`)),
      add: async (request: string) => void store.set(request, answer("static", 200, "text/javascript")),
    };
  };
  return {
    stores,
    api: {
      open,
      keys: async () => [...stores.keys()],
      delete: async (name: string) => stores.delete(name),
      match: async (request: string | Request, options: { cacheName: string }) => stores.get(options.cacheName)?.get(key(request)),
    },
  };
}

function worker(network: (path: string) => Fake | "offline") {
  const listeners: Record<string, (event: Record<string, unknown>) => void> = {};
  const self = {
    location: { origin: "https://marketeka.com" },
    addEventListener: (type: string, listener: (event: Record<string, unknown>) => void) => (listeners[type] = listener),
    skipWaiting: vi.fn(async () => undefined),
    clients: { claim: vi.fn(async () => undefined) },
    registration: { showNotification: vi.fn() },
  };
  const { stores, api } = fakeCaches();
  const fetch = vi.fn(async (request: string | { url: string }) => {
    const path = typeof request === "string" ? request : new URL(request.url).pathname;
    const result = network(path);
    if (result === "offline") throw new TypeError("Failed to fetch");
    return result;
  });
  // A Request as the worker uses one: an address and its options.
  class WorkerRequest {
    constructor(
      readonly url: string,
      readonly init?: RequestInit,
    ) {}
  }
  new Function("self", "caches", "fetch", "Response", "Request", readFileSync("public/sw.js", "utf8"))(self, api, fetch, { error: () => answer("", 0) }, WorkerRequest);

  const waited: Promise<unknown>[] = [];
  const lifecycle = async (type: string) => {
    listeners[type]({ waitUntil: (p: Promise<unknown>) => waited.push(p) });
    await Promise.all(waited);
  };
  const visit = async (path: string, init: { mode?: string; method?: string } = {}) => {
    let responded: Promise<Fake> | null = null;
    listeners.fetch({
      request: { url: `https://marketeka.com${path}`, method: init.method ?? "GET", mode: init.mode ?? "navigate" },
      respondWith: (p: Promise<Fake>) => (responded = p),
    });
    return responded === null ? null : await (responded as Promise<Fake>);
  };
  return { stores, fetch, lifecycle, visit, self };
}

const pages = (stores: Map<string, Map<string, Fake>>) => [...(stores.get("marketeka-pages-v1")?.keys() ?? [])];

describe("the service worker offline (K-4-23)", () => {
  it("keeps the offline page of each language with the files it needs, when it installs", async () => {
    const { stores, lifecycle, self } = worker((path) => answer(`<link href="/_next/static/css/app.css"><script src="/_next/static/chunks/${path.slice(1, 3)}.js"></script>`));
    await lifecycle("install");

    expect([...(stores.get("marketeka-shell-v1")?.keys() ?? [])].sort()).toEqual(["/en/offline", "/si/offline", "/ta/offline"]);
    expect([...(stores.get("marketeka-static-v1")?.keys() ?? [])].sort()).toEqual(["/_next/static/chunks/en.js", "/_next/static/chunks/si.js", "/_next/static/chunks/ta.js", "/_next/static/css/app.css"]);
    expect(self.skipWaiting).toHaveBeenCalled();
  });

  it("shows an ad page from the network, keeps it, and shows the kept copy when offline", async () => {
    let online = true;
    const { stores, visit } = worker(() => (online ? answer("<title>Axio · Marketeka</title>") : "offline"));

    expect((await visit("/si/ad/toyota-axio-01J"))?.body).toContain("Axio");
    expect(pages(stores)).toEqual(["/si/ad/toyota-axio-01J"]);

    online = false;
    expect((await visit("/si/ad/toyota-axio-01J?from=search"))?.body).toContain("Axio");
  });

  it("shows the offline page of the page's language for anything not kept", async () => {
    let online = true;
    const { lifecycle, visit } = worker((path) => (online ? answer(`offline page ${path}`) : "offline"));
    await lifecycle("install");
    online = false;

    expect((await visit("/ta/ads/kandy"))?.body).toBe("offline page /ta/offline");
    expect((await visit("/si/account"))?.body).toBe("offline page /si/offline");
    expect((await visit("/something"))?.body).toBe("offline page /en/offline");
  });

  it("keeps only public pages: the home pages and ads, never a member's own pages", async () => {
    const { stores, visit } = worker(() => answer("<title>x</title>"));
    for (const path of ["/en", "/si/", "/en/ad/a-1", "/en/account", "/en/messages/01J", "/en/post", "/en/ads/kandy", "/en/sign-in"]) await visit(path);

    expect(pages(stores).sort()).toEqual(["/en", "/en/ad/a-1", "/si/"]);
  });

  it("keeps the 30 newest pages, and forgets an ad no longer on the site", async () => {
    let gone = false;
    const { stores, visit } = worker(() => (gone ? answer("gone", 410) : answer("<title>x</title>")));
    for (let n = 1; n <= 32; n++) await visit(`/en/ad/ad-${n}`);

    expect(pages(stores)).toHaveLength(30);
    expect(pages(stores)).not.toContain("/en/ad/ad-1");
    expect(pages(stores)).toContain("/en/ad/ad-32");

    gone = true;
    expect((await visit("/en/ad/ad-32"))?.status).toBe(410);
    expect(pages(stores)).not.toContain("/en/ad/ad-32");
  });

  it("leaves other requests alone: other sites, forms, the API, and what is not a page", async () => {
    const { visit, fetch } = worker(() => answer("x"));

    expect(await visit("/en/ad/a-1", { method: "POST" })).toBeNull();
    expect(await visit("/api/v1/meta", { mode: "cors" })).toBeNull();
    expect(fetch).not.toHaveBeenCalled();
  });

  it("serves the site's static files from the device once fetched", async () => {
    const { visit, fetch } = worker(() => answer("chunk", 200, "text/javascript"));
    await visit("/_next/static/chunks/app.js", { mode: "no-cors" });
    await visit("/_next/static/chunks/app.js", { mode: "no-cors" });

    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it("drops the caches of an older version when it takes over", async () => {
    const { stores, lifecycle, self } = worker(() => answer("x"));
    stores.set("marketeka-pages-v0", new Map());
    stores.set("someone-else", new Map());
    await lifecycle("activate");

    expect([...stores.keys()]).toEqual(["someone-else"]);
    expect(self.clients.claim).toHaveBeenCalled();
  });
});
