import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { ChatMenu } from "@/components/chat/ChatMenu";
import { Warnings } from "@/components/chat/ConversationView";
import { PostSteps } from "@/components/post/PostSteps";
import { getDictionary } from "@/i18n/dictionaries";
import { appScript, TAB_KEY } from "@/lib/pwa/saver";
import { clickEvent, track, viewEvent } from "./events";

// Rendered outside the app: a stand-in for Next.js's router (the block button uses it).
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const EVENTS = "https://api.marketeka.com/api/v1/events";

type Element = { attributes: Map<string, string>; getAttribute(name: string): string | null; setAttribute(name: string, value: string): void; closest(selector: string): Element | null };

function element(attributes: Record<string, string>): Element {
  const map = new Map(Object.entries(attributes));
  const el: Element = {
    attributes: map,
    getAttribute: (name) => map.get(name) ?? null,
    setAttribute: (name, value) => void map.set(name, value),
    closest: (selector) => (selector === "[data-event]" && map.has("data-event") ? el : null),
  };
  return el;
}

/**
 * Runs the app script's analytics against a fake browser: a page with some marked elements, its
 * storage, the beacon, and (if given) the browser's performance entries.
 */
function page({ path = "/en/ads/sri-lanka/cars", views = [] as Element[], privacy = false, production = true, entries = {} as Record<string, object[]> } = {}) {
  const listeners: Record<string, ((event: unknown) => void)[]> = {};
  const on = (type: string, listener: (event: unknown) => void) => void (listeners[type] ??= []).push(listener);
  const fire = (type: string, event: unknown = {}) => (listeners[type] ?? []).forEach((listener) => listener(event));
  const tab = new Map<string, string>();
  const beacons: { url: string; body: { platform: string; anon: string; events: { name: string; at: number; props: Record<string, unknown> }[] } }[] = [];
  const window: Record<string, unknown> = {};
  const document = {
    visibilityState: "visible",
    body: {},
    documentElement: { getAttribute: () => null, setAttribute: () => undefined, removeAttribute: () => undefined },
    querySelectorAll: (selector: string) => (selector.startsWith("[data-event-view]") ? views.filter((v) => !v.attributes.has("data-event-sent")) : []),
    addEventListener: on,
  };
  const navigator = {
    onLine: true,
    connection: { effectiveType: "3g" },
    globalPrivacyControl: privacy,
    sendBeacon: (url: string, body: string) => beacons.push({ url, body: JSON.parse(body) }) > 0,
  };
  class PerformanceObserver {
    constructor(private readonly callback: (list: { getEntries(): object[] }) => void) {}
    observe(options: { type: string }) {
      if (!(options.type in entries)) throw new TypeError("not supported");
      this.callback({ getEntries: () => entries[options.type] });
    }
  }
  const sessionStorage = { getItem: (key: string) => tab.get(key) ?? null, setItem: (key: string, value: string) => void tab.set(key, value) };
  new Function(
    "document", "localStorage", "navigator", "addEventListener", "window", "sessionStorage", "location", "PerformanceObserver", "MutationObserver", "fetch",
    appScript(production, EVENTS),
  )(document, { getItem: () => null, setItem: () => undefined }, navigator, on, window, sessionStorage, { pathname: path }, PerformanceObserver, class { observe() {} }, vi.fn());

  return {
    window,
    tab,
    beacons,
    loaded: () => fire("DOMContentLoaded"),
    click: (target: Element) => fire("click", { target }),
    hide: () => {
      document.visibilityState = "hidden";
      fire("visibilitychange");
    },
  };
}

describe("product analytics in the browser (K-4-25)", () => {
  it("sends what the page marks, once, with a random id of this tab, when the page is hidden", () => {
    const results = element(viewEvent("search.results", { results: 86, page: 1, words: true, filters: 2, category: "cars", sort: "relevance" }));
    const tab = page({ views: [results] });
    tab.loaded();
    tab.loaded();
    tab.click(element(clickEvent("search.click", { position: 3, page: 1 })));
    expect(tab.beacons).toHaveLength(0);

    tab.hide();
    expect(tab.beacons).toHaveLength(1);
    const [{ url, body }] = tab.beacons;
    expect(url).toBe(EVENTS);
    expect(body.platform).toBe("web");
    expect(body.anon).toMatch(/^[a-z0-9]{24}$/);
    expect(tab.tab.get(TAB_KEY)).toBe(body.anon);
    expect(body.events.map((event) => [event.name, event.props])).toEqual([
      ["search.results", { results: 86, page: 1, words: true, filters: 2, category: "cars", sort: "relevance" }],
      ["search.click", { position: 3, page: 1 }],
    ]);
  });

  it("measures the page's Core Web Vitals where the browser can, by page type and network", () => {
    const tab = page({
      path: "/si/ad/toyota-axio-01J",
      entries: { "largest-contentful-paint": [{ startTime: 1800.4567 }], "layout-shift": [{ value: 0.04, hadRecentInput: false }, { value: 0.5, hadRecentInput: true }] },
    });
    tab.hide();
    tab.hide();

    expect(tab.beacons).toHaveLength(1);
    expect(tab.beacons[0].body.events.map((event) => event.props)).toEqual([
      { metric: "LCP", value: 1800.457, page: "ad", network: "3g" },
      { metric: "CLS", value: 0.04, page: "ad", network: "3g" },
    ]);
  });

  it("sends nothing when the browser asks not to be tracked, nor outside production", () => {
    const quiet = page({ privacy: true, views: [element(viewEvent("search.results", { results: 1, page: 1, words: false, filters: 0 }))] });
    quiet.loaded();
    quiet.hide();
    expect(quiet.beacons).toEqual([]);

    const development = page({ production: false });
    expect(development.window.marketekaTrack).toBeUndefined();
  });

  it("lets client components send through the script, and does nothing without it", () => {
    const tab = page();
    const marketekaTrack = tab.window.marketekaTrack as (name: string, props: object) => void;
    vi.stubGlobal("window", { marketekaTrack });
    track("posting.submitted", { category: "cars" });
    vi.unstubAllGlobals();
    tab.hide();
    expect(tab.beacons[0].body.events[0]).toMatchObject({ name: "posting.submitted", props: { category: "cars" } });

    vi.stubGlobal("window", {});
    expect(() => track("posting.submitted", {})).not.toThrow();
    vi.unstubAllGlobals();
  });
});

describe("what pages mark for analytics (K-4-25)", () => {
  it("marks each posting step shown, with the draft's category", () => {
    const markup = renderToStaticMarkup(<PostSteps t={getDictionary("ta")} current={3} category="cars" />);
    expect(markup).toContain('data-event-view="posting.step"');
    expect(markup).toContain('data-event-props="{&quot;step&quot;:&quot;details&quot;,&quot;category&quot;:&quot;cars&quot;}"');
  });

  it("marks each chat warning shown, and Report opened after one", () => {
    const warnings = renderToStaticMarkup(<Warnings warnings={[{ key: "advance", text: "Never pay an advance." }]} />);
    expect(warnings).toContain('data-event-view="chat.warning_shown"');

    const t = { ...getDictionary("en").chat, network: "", unknown: "" };
    const after = renderToStaticMarkup(<ChatMenu locale="en" conversationId="01J" name="A" canBlock={false} blockedByMe={false} warning="advance" t={t} />);
    const without = renderToStaticMarkup(<ChatMenu locale="en" conversationId="01J" name="A" canBlock={false} blockedByMe={false} t={t} />);
    expect(after).toContain('data-event="chat.warning_report"');
    expect(without).not.toContain("data-event=");
  });
});
