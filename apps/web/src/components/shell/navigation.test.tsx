import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { badgeText, badgesNow, refreshBadges, setBadges } from "@/lib/member/badges";
import { BottomNavLinks, TopNavLinks } from "./Navigation";
import { navItems } from "./nav";

const t = getDictionary("si");
const items = navItems("si", t.nav);

describe("the unread count on Messages (K-4-01)", () => {
  it("shows the count on the icon and says it in words, in both bars", () => {
    const bottom = renderToStaticMarkup(<BottomNavLinks items={items} label={t.nav.label} unreadLabel={t.nav.unread} unread={3} />);
    expect(bottom).toContain('<span aria-hidden="true"');
    expect(bottom).toMatch(/>3<\/span>/);
    expect(bottom).toContain('<span class="sr-only">, නොකියවූ 3</span>');

    const top = renderToStaticMarkup(<TopNavLinks items={items} label={t.nav.label} unreadLabel={t.nav.unread} unread={12} />);
    expect(top).toMatch(/>9\+<\/span>/);
    expect(top).toContain('<span class="sr-only">, නොකියවූ 12</span>');
  });

  it("shows nothing while there is nothing unread, or the count is not known", () => {
    const none = renderToStaticMarkup(<BottomNavLinks items={items} label={t.nav.label} unreadLabel={t.nav.unread} />);
    expect(none).not.toContain("sr-only");
    expect(none).not.toContain("bg-danger");
  });

  it("asks once for both counts, keeps them when there is no connection, and forgets them for a guest", async () => {
    const GET = vi
      .fn()
      .mockResolvedValueOnce({ data: { data: { notifications: 1, messages: 4 } } })
      .mockRejectedValueOnce(new Error("offline"))
      .mockResolvedValueOnce({ data: undefined, error: { error: { code: "unauthenticated" } } });
    setBadges(null);

    await refreshBadges({ GET } as never);
    expect(GET).toHaveBeenCalledWith("/me/unread");
    expect(badgesNow()).toEqual({ notifications: 1, messages: 4 });

    await refreshBadges({ GET } as never);
    expect(badgesNow()).toEqual({ notifications: 1, messages: 4 });

    await refreshBadges({ GET } as never);
    expect(badgesNow()).toBeNull();

    expect(badgeText(9)).toBe("9");
    expect(badgeText(10)).toBe("9+");
  });
});
