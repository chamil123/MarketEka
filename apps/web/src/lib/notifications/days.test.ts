import { describe, expect, it } from "vitest";
import type { Notice } from "@/lib/api/notifications";
import { bellLabel, byDay, dayOf } from "./days";

const notice = (id: string, created_at: string): Notice => ({ id, type: "ad_live", group: "ads", title: "t", text: "x", path: "/account", read: false, created_at });

describe("the notification centre (K-2-22)", () => {
  it("groups notices by day in Sri Lanka's time, keeping their order", () => {
    // 20:00 UTC on the 27th is 01:30 on the 28th in Colombo.
    expect(dayOf("2026-11-27T20:00:00Z")).toBe("2026-11-28");
    const groups = byDay([notice("a", "2026-11-28T10:00:00Z"), notice("b", "2026-11-27T20:00:00Z"), notice("c", "2026-11-27T10:00:00Z")]);
    expect(groups.map((g) => [g.day, g.notices.map((n) => n.id)])).toEqual([
      ["2026-11-28", ["a", "b"]],
      ["2026-11-27", ["c"]],
    ]);
  });

  it("says how many are unread on the bell, and only then", () => {
    const t = { label: "Notifications", unread: "Notifications, {count} unread" };
    expect(bellLabel(3, t)).toBe("Notifications, 3 unread");
    expect(bellLabel(0, t)).toBe("Notifications");
    expect(bellLabel(null, t)).toBe("Notifications");
  });
});
