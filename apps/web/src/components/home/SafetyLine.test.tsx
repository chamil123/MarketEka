import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { topicOfTheDay } from "@/lib/api/safety";
import { SafetyLine } from "./SafetyLine";

vi.mock("next/cache", () => ({ cacheLife: vi.fn() }));

describe("the home page's safety line (K-3-11)", () => {
  const topics = ["vehicle", "property_sale", "rental"];

  it("gives each topic in turn, a new one each day in Sri Lanka", () => {
    const days = ["2026-12-10T00:00:00+05:30", "2026-12-11T00:00:00+05:30", "2026-12-12T00:00:00+05:30", "2026-12-13T00:00:00+05:30"];
    const picked = days.map((day) => topicOfTheDay(topics, new Date(day)));

    expect(new Set(picked.slice(0, 3))).toEqual(new Set(topics));
    expect(picked[3]).toBe(picked[0]);
    // Colombo's day, not the server's: 23:59 and 00:01 there are different days, though both are the same UTC date.
    expect(topicOfTheDay(topics, new Date("2026-12-10T23:59:00+05:30"))).toBe(picked[0]);
    expect(topicOfTheDay(topics, new Date("2026-12-11T00:01:00+05:30"))).toBe(picked[1]);
    expect(topicOfTheDay([], new Date())).toBeNull();
  });

  it("shows the day's topic with a link to its page, in the page's language", () => {
    const t = getDictionary("si");
    const html = renderToStaticMarkup(<SafetyLine locale="si" t={t} topic={{ key: "vehicle", title: "වාහන", short: "වාහනය බලන්න." }} />);

    expect(html).toContain("වාහන: </strong>වාහනය බලන්න.");
    expect(html).toContain('href="/si/safety/vehicle"');
    expect(html).not.toContain(t.home.safety);
  });

  it("keeps the page's own line and the safety centre when the API has no topic", () => {
    const t = getDictionary("ta");
    const html = renderToStaticMarkup(<SafetyLine locale="ta" t={t} topic={null} />);

    expect(html).toContain(t.home.safety);
    expect(html).toContain('href="/ta/safety"');
  });
});
