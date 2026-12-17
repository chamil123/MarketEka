import { renderToStaticMarkup } from "react-dom/server";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { cardText } from "@/components/search/AdCard";
import { getDictionary } from "@/i18n/dictionaries";
import type { ViewedAd } from "@/lib/api/viewed";
import { fill } from "@/i18n/fill";
import { deviceViews, forgetDeviceView, forgetDeviceViews, mergeDeviceViews, rememberView, VIEWED_MAX } from "@/lib/member/viewed";
import { ForgetViewed } from "./RecentlyViewed";
import { ViewedAdList } from "./ViewedAdList";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/en/recent" }));

const A = "01JAAAAAAAAAAAAAAAAAAAAAAA";
const B = "01JBBBBBBBBBBBBBBBBBBBBBBB";
const C = "01JCCCCCCCCCCCCCCCCCCCCCCC";
const now = new Date("2026-12-06T10:00:00Z");

function memoryStorage(initial?: unknown) {
  const items = new Map<string, string>(initial === undefined ? [] : [["marketeka.viewed", typeof initial === "string" ? initial : JSON.stringify(initial)]]);
  return {
    getItem: (key: string) => items.get(key) ?? null,
    setItem: (key: string, value: string) => void items.set(key, value),
    removeItem: (key: string) => void items.delete(key),
    items,
  };
}

const ago = (days: number) => new Date(now.getTime() - days * 24 * 3600 * 1000).toISOString();

describe("recently viewed on a guest's device (K-4-15)", () => {
  it("keeps the latest view of each ad first, and forgets what is too old or unreadable", () => {
    const storage = memoryStorage([
      { id: A, at: ago(2) },
      { id: B, at: ago(1) },
      { id: A, at: ago(3) },
      { id: C, at: ago(91) },
      { id: "../not-an-ad", at: ago(1) },
      { id: C, at: "yesterday" },
      "junk",
    ]);
    expect(deviceViews(storage, now)).toEqual([
      { id: B, at: ago(1) },
      { id: A, at: ago(2) },
    ]);
    expect(deviceViews(memoryStorage("{not json"), now)).toEqual([]);
    expect(deviceViews(memoryStorage({ id: A }), now)).toEqual([]);
    expect(deviceViews(undefined, now)).toEqual([]);
  });

  it("puts an ad opened again at the top, and keeps at most 50", () => {
    const storage = memoryStorage();
    rememberView(storage, A, new Date(ago(2)));
    rememberView(storage, B, new Date(ago(1)));
    rememberView(storage, A, now);
    expect(deviceViews(storage, now).map((view) => view.id)).toEqual([A, B]);

    const many = memoryStorage(Array.from({ length: 60 }, (_, i) => ({ id: `01J${String(i).padStart(23, "0")}`, at: ago(1 + i / 100) })));
    rememberView(many, A, now);
    const views = deviceViews(many, now);
    expect(views).toHaveLength(VIEWED_MAX);
    expect(views[0].id).toBe(A);
  });

  it("takes one ad off the list and keeps the others in their order", () => {
    const storage = memoryStorage([
      { id: A, at: ago(1) },
      { id: B, at: ago(2) },
      { id: C, at: ago(3) },
    ]);
    forgetDeviceView(storage, B, now);
    expect(deviceViews(storage, now).map((view) => view.id)).toEqual([A, C]);
    forgetDeviceView(undefined, A, now);
  });

  it("counts a time to come as now, and keeps working when storage refuses", () => {
    expect(deviceViews(memoryStorage([{ id: A, at: "2030-01-01T00:00:00Z" }]), now)).toEqual([{ id: A, at: now.toISOString() }]);

    const refusing = {
      getItem: () => {
        throw new Error("blocked");
      },
      setItem: () => {
        throw new Error("full");
      },
      removeItem: () => {
        throw new Error("blocked");
      },
    };
    expect(() => deviceViews({ getItem: () => "[]" }, now)).not.toThrow();
    expect(() => rememberView({ ...refusing, getItem: () => "[]" }, A, now)).not.toThrow();
    expect(() => forgetDeviceViews(refusing)).not.toThrow();
  });

  it("gives the views to the member's account when they sign in, then forgets them", async () => {
    const storage = memoryStorage([{ id: A, at: ago(1) }]);
    const POST = vi.fn(async () => ({ response: { ok: true } }));
    const api = { POST } as unknown as Parameters<typeof mergeDeviceViews>[0];

    expect(await mergeDeviceViews(api, storage)).toBe(true);
    expect(POST).toHaveBeenCalledWith("/me/recently-viewed", { body: { views: [{ id: A, viewed_at: ago(1) }] } });
    expect(storage.items.size).toBe(0);

    // Nothing to give: no request.
    expect(await mergeDeviceViews(api, storage)).toBe(false);
    expect(POST).toHaveBeenCalledTimes(1);
  });

  it("keeps the views on the device when the account cannot take them", async () => {
    const storage = memoryStorage([{ id: A, at: ago(1) }]);
    const refused = { POST: vi.fn(async () => ({ response: { ok: false } })) } as unknown as Parameters<typeof mergeDeviceViews>[0];
    const offline = { POST: vi.fn(async () => Promise.reject(new Error("offline"))) } as unknown as Parameters<typeof mergeDeviceViews>[0];

    expect(await mergeDeviceViews(refused, storage)).toBe(false);
    expect(await mergeDeviceViews(offline, storage)).toBe(false);
    expect(storage.items.size).toBe(1);
  });
});

describe("recording the ad page being read (K-4-15)", () => {
  // Who is reading is asked once a page, shared with the hearts: each case starts afresh.
  beforeEach(() => {
    vi.resetModules();
  });

  async function record(status: number, storage = memoryStorage()) {
    const { recordView } = await import("@/lib/member/viewed");
    const GET = vi.fn(async () => (status === 200 ? { data: { data: [] }, response: { status } } : { data: undefined, response: { status } }));
    const PUT = vi.fn(async () => ({ response: { ok: true } }));
    const POST = vi.fn(async () => ({ response: { ok: true } }));
    await recordView({ GET, PUT, POST } as never, storage, A);
    return { PUT, POST, storage };
  }

  it("keeps a guest's view on their device only", async () => {
    const { PUT, POST, storage } = await record(401);
    expect(PUT).not.toHaveBeenCalled();
    expect(POST).not.toHaveBeenCalled();
    expect(deviceViews(storage).map((view) => view.id)).toEqual([A]);
  });

  it("keeps a member's view in their account, and brings in what this device kept", async () => {
    const { PUT, POST, storage } = await record(200, memoryStorage([{ id: B, at: new Date().toISOString() }]));
    expect(PUT).toHaveBeenCalledWith("/me/recently-viewed/{id}", { params: { path: { id: A } } });
    expect(POST).toHaveBeenCalledTimes(1);
    expect(storage.items.size).toBe(0);
  });

  it("keeps the view on the device while it is not known who is reading", async () => {
    const { PUT, storage } = await record(503);
    expect(PUT).not.toHaveBeenCalled();
    expect(deviceViews(storage).map((view) => view.id)).toEqual([A]);
  });
});

describe("the recently viewed list (K-4-15)", () => {
  const t = getDictionary("en");
  const text = { card: cardText(t), recent: t.recent };
  const viewed = (id: string, more: Partial<ViewedAd> = {}): ViewedAd => ({
    ad: {
      id,
      slug: "toyota-axio-2017",
      title: "Toyota Axio 2017",
      text_lang: "en",
      ad_type: "sell",
      price: { amount_minor: 485_000_000, currency: "LKR", period: null },
      place: { city: "Kandy", district: "Kandy" },
      facts: [],
      photo: null,
      photo_count: 0,
      seller_kind: "private",
      seller_phone_verified: false,
      seller_verified_business: false, urgent: false, reserved: false,
      published_at: "2026-12-01T10:00:00Z",
    },
    available: true,
    viewed_at: "2026-12-06T08:00:00Z",
    ...more,
  });

  it("shows each ad, when it was opened, and one no longer on the site", () => {
    const html = renderToStaticMarkup(<ViewedAdList ads={[viewed(A), viewed(B, { available: false, viewed_at: null })]} locale="en" t={text} now={now} />);
    expect(html).toContain("Toyota Axio 2017");
    expect(html).toContain("Viewed 2 hours ago");
    expect(html).toContain(t.recent.unavailable);
    expect(html.match(/Viewed /g)).toHaveLength(1);
  });

  it("draws the button that takes an ad off the list under its card, named for the ad", () => {
    const html = renderToStaticMarkup(
      <ViewedAdList
        ads={[viewed(A), viewed(B)]}
        locale="en"
        t={text}
        now={now}
        remove={(item) => <ForgetViewed id={item.ad.id} locale="en" t={{ remove: t.recent.remove, title: fill(t.recent.removeLabel, { title: item.ad.title }), removed: t.recent.removed, network: t.errors.network }} />}
      />,
    );
    expect(html.match(/aria-label="Remove Toyota Axio 2017 from the list"/g)).toHaveLength(2);
    expect(html).toContain(`>${t.recent.remove}</button>`);
    expect(renderToStaticMarkup(<ViewedAdList ads={[viewed(A)]} locale="en" t={text} now={now} />)).not.toContain(t.recent.remove);
  });

  it("says when there is nothing yet", () => {
    expect(renderToStaticMarkup(<ViewedAdList ads={[]} locale="en" t={text} now={now} />)).toContain(t.recent.empty);
  });

  it("has every text in Sinhala and Tamil", () => {
    for (const locale of ["si", "ta"] as const) {
      const recent = getDictionary(locale).recent;
      expect(Object.keys(recent)).toEqual(Object.keys(t.recent));
      expect(recent.viewed).toContain("{time}");
      expect(recent.removeLabel).toContain("{title}");
      for (const value of Object.values(recent)) expect(value).not.toBe("");
    }
  });
});
