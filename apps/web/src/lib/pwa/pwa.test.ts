import { describe, expect, it, vi } from "vitest";
import { pageTitle } from "@/components/pwa/KeptPages";
import { getDictionary } from "@/i18n/dictionaries";
import { webManifest } from "./manifest";
import { appScript, SAVER_KEY, saverOn } from "./saver";

describe("the web app manifest (K-4-23)", () => {
  it("names and opens the app in the language it was installed from, as one app", () => {
    const si = webManifest("si", getDictionary("si"));

    expect(si).toMatchObject({ id: "/", name: "මාකටේකා", lang: "si", start_url: "/si", scope: "/", display: "standalone", theme_color: "#111032" });
    expect(si.description).toBe(getDictionary("si").tagline);
    expect(webManifest("ta", getDictionary("ta")).start_url).toBe("/ta");
    expect(webManifest("en", getDictionary("en")).id).toBe(si.id);
  });

  it("has icons for the install prompt, the home screen and shaped icons, and shortcuts in its language", () => {
    const en = webManifest("en", getDictionary("en"));

    expect(en.icons?.map((icon) => `${icon.src} ${icon.sizes} ${icon.purpose}`)).toEqual([
      "/icons/icon-192.png 192x192 any",
      "/icons/icon-512.png 512x512 any",
      "/icons/icon-maskable-512.png 512x512 maskable",
      "/icons/icon.svg any any",
    ]);
    expect(en.shortcuts?.map((shortcut) => [shortcut.name, shortcut.url])).toEqual([
      ["Post an ad", "/en/post"],
      ["Messages", "/en/messages"],
      ["Search", "/en/ads"],
    ]);
  });
});

describe("data saver (K-4-23)", () => {
  const storage = (value: string | null) => ({ getItem: (key: string) => (key === SAVER_KEY ? value : null) });

  it("follows the visitor's choice, else the browser's save-data signal", () => {
    expect(saverOn({ localStorage: storage("on"), navigator: {} })).toBe(true);
    expect(saverOn({ localStorage: storage("off"), navigator: { connection: { saveData: true } } })).toBe(false);
    expect(saverOn({ localStorage: storage(null), navigator: { connection: { saveData: true } } })).toBe(true);
    expect(saverOn({ localStorage: storage(null), navigator: { connection: { saveData: false } } })).toBe(false);
    expect(saverOn({ localStorage: storage(null), navigator: {} })).toBe(false);
    const blocked = { getItem: () => { throw new Error("SecurityError"); } };
    expect(saverOn({ localStorage: blocked, navigator: { connection: { saveData: true } } })).toBe(true);
  });

  it("marks the page before it draws, by the same rule, and never breaks it", () => {
    expect(app({ choice: "on" }).html.get("data-saver")).toBe("on");
    expect(app({ saveData: true }).html.get("data-saver")).toBe("on");
    expect(app({ choice: "off", saveData: true }).html.has("data-saver")).toBe(false);
    expect(app({}).html.has("data-saver")).toBe(false);
    expect(app({ saveData: true, failing: true }).html.has("data-saver")).toBe(false);
    expect(appScript(true)).not.toMatch(/<\/script/i);
  });

  it("turns data saver on and off from the switch, keeps the choice, and says its state", () => {
    const page = app({});
    page.fire("DOMContentLoaded");
    expect(page.toggle.pressed).toBe("false");

    page.click("[data-saver-toggle]");
    expect(page.html.get("data-saver")).toBe("on");
    expect(page.stored[SAVER_KEY]).toBe("on");
    expect(page.toggle.pressed).toBe("true");

    page.click("[data-saver-toggle]");
    expect(page.html.has("data-saver")).toBe(false);
    expect(page.stored[SAVER_KEY]).toBe("off");
    expect(page.toggle.pressed).toBe("false");
  });

  it("shows the rest of a gallery's photos on a tap", () => {
    const page = app({ choice: "on" });
    page.click("[data-saver-show]");
    expect(page.gallery.shown).toBe(true);
  });
});

describe("the app script's other parts (K-4-23)", () => {
  it("marks the page while the device is offline", () => {
    const page = app({ online: false });
    expect(page.html.has("data-offline")).toBe(true);

    page.navigator.onLine = true;
    page.windowListeners.online();
    expect(page.html.has("data-offline")).toBe(false);
  });

  it("registers the service worker once the page has loaded, in production builds only", () => {
    const production = app({ production: true });
    expect(production.register).not.toHaveBeenCalled();
    production.windowListeners.load();
    expect(production.register).toHaveBeenCalledWith("/sw.js", { scope: "/", updateViaCache: "none" });

    const development = app({});
    expect(development.windowListeners.load).toBeUndefined();
  });
});

describe("the top bar over the home page's band (D23)", () => {
  it("marks the page scrolled once it has moved, and unmarks it back at the top", () => {
    const page = globalThis as { scrollY?: number };
    try {
      page.scrollY = 0;
      const { html, windowListeners } = app({});
      expect(html.has("data-scrolled")).toBe(false);

      page.scrollY = 120;
      windowListeners.scroll();
      expect(html.has("data-scrolled")).toBe(true);

      page.scrollY = 0;
      windowListeners.scroll();
      expect(html.has("data-scrolled")).toBe(false);
    } finally {
      delete page.scrollY;
    }
  });
});

/** Runs the app script against a fake page: its <html>, one switch, one gallery, storage and network. */
function app({ choice = null, saveData, online = true, production = false, failing = false }: { choice?: string | null; saveData?: boolean; online?: boolean; production?: boolean; failing?: boolean }) {
  const html = new Map<string, string>();
  const documentElement = {
    getAttribute: (name: string) => html.get(name) ?? null,
    setAttribute: (name: string, value: string) => void html.set(name, value),
    removeAttribute: (name: string) => void html.delete(name),
  };
  const toggle = { pressed: "", setAttribute: (_name: string, value: string) => void (toggle.pressed = value) };
  const gallery = { shown: false, setAttribute: () => void (gallery.shown = true) };
  const listeners: Record<string, (event: unknown) => void> = {};
  const windowListeners: Record<string, () => void> = {};
  const stored: Record<string, string> = {};
  const register = vi.fn(async () => undefined);
  const navigator = { onLine: online, connection: saveData === undefined ? undefined : { saveData }, serviceWorker: { register } };
  const document = {
    documentElement,
    querySelectorAll: () => [toggle],
    addEventListener: (type: string, listener: (event: unknown) => void) => void (listeners[type] = listener),
  };
  const localStorage = {
    getItem: () => {
      if (failing) throw new Error("blocked");
      return choice;
    },
    setItem: (key: string, value: string) => void (stored[key] = value),
  };
  new Function("document", "localStorage", "navigator", "addEventListener", appScript(production))(document, localStorage, navigator, (type: string, listener: () => void) => void (windowListeners[type] = listener));

  // A tap on an element matching the selector, inside the gallery.
  const target = (selector: string) => ({
    closest: (wanted: string) => (wanted === selector ? { closest: (outer: string) => (outer === "[data-saver-gallery]" ? gallery : null) } : null),
  });
  return {
    html,
    toggle,
    gallery,
    stored,
    register,
    navigator,
    windowListeners,
    fire: (type: string) => listeners[type]({}),
    click: (selector: string) => listeners.click({ target: target(selector) }),
  };
}

describe("pages kept for offline use (K-4-23)", () => {
  it("lists a kept page by its title, without the brand", () => {
    expect(pageTitle("<html><head><title>Toyota Axio 2017 &amp; spare tyre · Marketeka</title></head></html>", "Marketeka")).toBe("Toyota Axio 2017 & spare tyre");
    expect(pageTitle("<title>Marketeka</title>", "Marketeka")).toBe("Marketeka");
    expect(pageTitle("<p>no title</p>", "Marketeka")).toBeNull();
  });
});
