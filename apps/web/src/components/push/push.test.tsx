import { readFileSync } from "node:fs";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { serviceWorkerHeaders } from "@/lib/edge/policy";
import { keyBytes, pushSupport, subscriptionBody } from "@/lib/push/device";
import { PushSwitchView, type PushState } from "./PushSwitch";

const t = { ...getDictionary("en").push, unknown: getDictionary("en").errors.unknown };

describe("what this browser allows (K-4-13)", () => {
  const browser = (permission: NotificationPermission, more: object = {}) => ({
    isSecureContext: true,
    navigator: { serviceWorker: {} as ServiceWorkerContainer },
    PushManager: class {},
    Notification: { permission },
    ...more,
  });

  it("reads the permission the member gave", () => {
    expect(pushSupport(browser("default"))).toBe("ask");
    expect(pushSupport(browser("granted"))).toBe("allowed");
    expect(pushSupport(browser("denied"))).toBe("blocked");
  });

  it("knows a browser without web push, or a page not on https", () => {
    expect(pushSupport(browser("default", { PushManager: undefined }))).toBe("unsupported");
    expect(pushSupport(browser("default", { navigator: {} }))).toBe("unsupported");
    expect(pushSupport(browser("default", { isSecureContext: false }))).toBe("unsupported");
    expect(pushSupport({})).toBe("unsupported");
  });

  it("turns the API's key into the bytes the browser subscribes with", () => {
    const bytes = keyBytes("BTBZMqHH6r4Tts7J_aSIgg");
    expect(bytes).toHaveLength(16);
    expect(Buffer.from(bytes).toString("base64url")).toBe("BTBZMqHH6r4Tts7J_aSIgg");
  });

  it("sends the API the subscription's address and keys, or nothing when one is missing", () => {
    const keys = { p256dh: "BCVx", auth: "BTBZ" };
    expect(subscriptionBody({ endpoint: "https://fcm.googleapis.com/fcm/send/a", keys, expirationTime: null })).toEqual({ endpoint: "https://fcm.googleapis.com/fcm/send/a", keys });
    expect(subscriptionBody({ endpoint: "https://fcm.googleapis.com/fcm/send/a" })).toBeNull();
  });
});

describe("the switch for alerts on this device (K-4-13)", () => {
  const render = (state: PushState) => renderToStaticMarkup(<PushSwitchView state={state} busy={false} t={t} />);

  it("shows nothing to a guest, or while push is off", () => {
    expect(render("hidden")).toBe("");
  });

  it("offers to turn alerts on, saying what they bring", () => {
    const markup = render("off");
    expect(markup).toContain(t.title);
    expect(markup).toContain(t.intro);
    expect(markup).toContain(`${t.turnOn}</button>`);
  });

  it("says they are on, and offers to turn them off", () => {
    const markup = render("on");
    expect(markup).toContain(t.on);
    expect(markup).toContain(`${t.turnOff}</button>`);
    expect(markup).not.toContain(t.turnOn);
  });

  it("explains a browser that blocks them, or cannot show them, with nothing to press", () => {
    expect(render("blocked")).toContain(t.blocked);
    expect(render("unsupported")).toContain(t.unsupported);
    expect(render("blocked")).not.toContain("<button");
  });

  it("has every text in Sinhala and Tamil", () => {
    for (const lang of ["si", "ta"] as const) {
      const push = getDictionary(lang).push;
      expect(Object.keys(push)).toEqual(Object.keys(t).filter((k) => k !== "unknown"));
      for (const text of Object.values(push)) expect(text).not.toBe("");
    }
  });
});

describe("the service worker (public/sw.js)", () => {
  type Listener = (event: Record<string, unknown>) => void;

  function worker(tabs: { url: string; focus: () => Promise<unknown> }[] = []) {
    const listeners: Record<string, Listener> = {};
    const self = {
      location: { origin: "https://marketeka.com" },
      addEventListener: (type: string, listener: Listener) => (listeners[type] = listener),
      skipWaiting: vi.fn(),
      registration: { showNotification: vi.fn(async () => undefined) },
      clients: { claim: vi.fn(async () => undefined), matchAll: vi.fn(async () => tabs), openWindow: vi.fn(async () => null) },
    };
    new Function("self", readFileSync("public/sw.js", "utf8"))(self);
    const waited: Promise<unknown>[] = [];
    const fire = (type: string, event: Record<string, unknown>) => listeners[type]({ ...event, waitUntil: (p: Promise<unknown>) => waited.push(p) });
    return { self, fire, settled: () => Promise.all(waited) };
  }

  const pushed = (message: unknown) => ({ data: { json: () => message } });

  it("shows the notice the API pushed, in its language, to open its page", async () => {
    const { self, fire, settled } = worker();
    fire("push", pushed({ title: "New ads for your saved search", body: "2 new ads", url: "/si/ads/cars?q=axio", tag: "/si/ads/cars?q=axio", lang: "si" }));
    await settled();

    expect(self.registration.showNotification).toHaveBeenCalledWith("New ads for your saved search", {
      body: "2 new ads",
      tag: "/si/ads/cars?q=axio",
      lang: "si",
      silent: false,
      icon: "/icons/icon-192.png",
      data: { url: "https://marketeka.com/si/ads/cars?q=axio" },
    });
  });

  it("shows a notice without sound or vibration in the member's quiet hours (K-4-14), and only when the API says so", async () => {
    for (const [silent, shown] of [
      [true, true],
      [false, false],
      ["yes", false],
      [undefined, false],
    ] as const) {
      const { self, fire, settled } = worker();
      fire("push", pushed({ title: "New message", url: "/en/messages/01J", silent }));
      await settled();
      expect(self.registration.showNotification).toHaveBeenCalledWith("New message", expect.objectContaining({ silent: shown }));
    }
  });

  it("never opens another site, whatever a message says", async () => {
    for (const url of ["https://scam.example/pay", "https://marketeka.com.scam.example/pay", "//scam.example/pay", "/\\scam.example", "javascript:alert(1)", 42]) {
      const { self, fire, settled } = worker();
      fire("push", pushed({ title: "Hi", url }));
      await settled();
      expect(self.registration.showNotification).toHaveBeenCalledWith("Hi", expect.objectContaining({ data: { url: "https://marketeka.com/" } }));
    }
  });

  it("shows nothing for a message without a title", async () => {
    const { self, fire } = worker();
    fire("push", pushed({ body: "no title" }));
    fire("push", { data: { json: () => JSON.parse("not json") } });
    expect(self.registration.showNotification).not.toHaveBeenCalled();
  });

  it("opens the page when the notice is tapped, or brings forward the tab already showing it", async () => {
    const notification = { close: vi.fn(), data: { url: "https://marketeka.com/en/messages/01J" } };
    const opening = worker();
    opening.fire("notificationclick", { notification });
    await opening.settled();
    expect(notification.close).toHaveBeenCalled();
    expect(opening.self.clients.openWindow).toHaveBeenCalledWith("https://marketeka.com/en/messages/01J");

    const tab = { url: "https://marketeka.com/en/messages/01J", focus: vi.fn(async () => undefined) };
    const focusing = worker([tab]);
    focusing.fire("notificationclick", { notification });
    await focusing.settled();
    expect(tab.focus).toHaveBeenCalled();
    expect(focusing.self.clients.openWindow).not.toHaveBeenCalled();
  });

  it("is never kept by the browser's cache or the edge", () => {
    expect(serviceWorkerHeaders()).toEqual([
      expect.objectContaining({ source: "/sw.js", headers: expect.arrayContaining([{ key: "Cache-Control", value: "no-cache" }, { key: "CDN-Cache-Control", value: "no-store" }]) }),
    ]);
  });
});
