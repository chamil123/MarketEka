import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { MyAdActions } from "./MyAdActions";

// Rendered outside the app: a stand-in for Next.js's router.
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const none = { edit: false, pause: false, resume: false, sold: false, renew: false, delete: true, reserve: false };
const t = { ...getDictionary("en").account.myAds, network: "", unknown: "" };
const render = (status: "live" | "returned" | "paused" | "expired" | "sold", actions: Partial<typeof none>, editing: string | null = null) =>
  renderToStaticMarkup(<MyAdActions locale="en" listing={{ id: "01M8FZX2RVG0TVW4JPENH73C27", status, actions: { ...none, ...actions }, editing }} t={t} />);

describe("what a seller may do with an ad (K-2-14)", () => {
  it("offers only what the API allows now", () => {
    const live = render("live", { edit: true, pause: true, sold: true });
    expect(live).toContain(">Change<");
    expect(live).toContain(">Pause<");
    expect(live).toContain(">Mark as sold<");
    expect(live).not.toContain("Renew");
    expect(live).toContain(">Delete<");

    const ended = render("expired", { renew: true });
    expect(ended).toContain("Renew, free");
    expect(ended).not.toContain(">Change<");
  });

  it("says fix and send again for a returned ad, and continues a change already open", () => {
    expect(render("returned", { edit: true })).toContain("Fix and send again");

    const open = render("live", { edit: true }, "01M8DRAFT00000000000000000");
    expect(open).toContain("Continue the change");
    expect(open).toContain('href="/en/post/01M8DRAFT00000000000000000/check"');
  });

  it("links a live ad to its boost page only while boosts are sold, and never a held one (K-6-07)", () => {
    const listing = { id: "01M8FZX2RVG0TVW4JPENH73C27", actions: none, editing: null };
    const link = 'href="/en/account/ads/01M8FZX2RVG0TVW4JPENH73C27/boost"';

    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, status: "live" }} t={t} boost="Boost" />)).toContain(link);
    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, status: "live" }} t={t} />)).not.toContain(link);
    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, status: "live", held: true }} t={t} boost="Boost" />)).not.toContain(link);
    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, status: "paused" }} t={t} boost="Boost" />)).not.toContain(link);
  });

  it("marks a live or paused ad reserved, and available again, when the API allows it (K-5-07)", () => {
    const listing = { id: "01M8FZX2RVG0TVW4JPENH73C27", status: "live" as const, editing: null };
    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, actions: { ...none, reserve: true } }} t={t} />)).toContain(`>${t.reserve}<`);
    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, reserved: true, actions: { ...none, reserve: true } }} t={t} />)).toContain(`>${t.unreserve}<`);
    expect(renderToStaticMarkup(<MyAdActions locale="en" listing={{ ...listing, actions: none }} t={t} />)).not.toContain(t.reserve);
  });

  it("has every My ads text in every language", () => {
    const keys = Object.keys(getDictionary("en").account.myAds).sort();
    for (const locale of ["si", "ta"] as const) {
      expect(Object.keys(getDictionary(locale).account.myAds).sort()).toEqual(keys);
    }
  });
});
