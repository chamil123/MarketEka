import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import type { Locale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import type { NotificationSettings } from "@/lib/api/notificationSettings";
import { NoticeChoicesView } from "./NoticeChoices";

const settings = (more: Partial<NotificationSettings> = {}): NotificationSettings => ({
  kinds: [
    { kind: "ads", email: true, push: true, fixed: false },
    { kind: "messages", email: false, push: true, fixed: false },
    { kind: "alerts", email: true, push: false, fixed: false },
    { kind: "account", email: true, push: true, fixed: true },
  ],
  email: true,
  quiet_hours: { on: true, from: "22:00", to: "07:00" },
  ...more,
});

const text = (locale: Locale) => ({ ...getDictionary(locale).notificationSettings, network: "network", unknown: "unknown" });

function render(more: Partial<NotificationSettings> = {}, busy = false, locale: Locale = "en") {
  return renderToStaticMarkup(<NoticeChoicesView locale={locale} settings={settings(more)} busy={busy} error={null} onChange={() => undefined} t={text(locale)} />);
}

/** The input of one switch, as rendered. */
function input(html: string, id: string): string {
  const match = html.match(new RegExp(`<input[^>]*id="${id}"[^>]*>`));
  if (!match) throw new Error(`no switch ${id}`);
  return match[0];
}

describe("notification settings (K-4-14)", () => {
  it("shows email and push for each kind of notice, as the member left them", () => {
    const html = render();
    for (const kind of ["Your ads", "Messages", "Search alerts", "Your account"]) expect(html).toContain(kind);
    expect(html).toContain("New ads for your saved searches");

    expect(input(html, "notice-ads-email")).toContain("checked");
    expect(input(html, "notice-messages-email")).not.toContain("checked");
    expect(input(html, "notice-alerts-push")).not.toContain("checked");
    expect(input(html, "notice-ads-push")).not.toContain("disabled");
  });

  it("shows notices about the account always on, and not a choice", () => {
    const html = render();
    for (const channel of ["email", "push"]) {
      expect(input(html, `notice-account-${channel}`)).toContain("checked");
      expect(input(html, `notice-account-${channel}`)).toContain("disabled");
    }
    expect(html).toContain("always sent");
  });

  it("explains that email needs a verified address, and offers no email switch until then", () => {
    expect(render()).not.toContain("verified email address");

    const html = render({ email: false });
    expect(html).toContain("Email reaches you once your account has a verified email address.");
    expect(input(html, "notice-ads-email")).toContain("disabled");
    expect(input(html, "notice-ads-push")).not.toContain("disabled");
  });

  it("writes quiet hours in the reader's language and time", () => {
    const html = render();
    expect(html).toMatch(/Quiet at night \((22:00|10:00\s?pm) to (07:00|7:00\s?am)\)/i);
    expect(input(html, "notice-quiet-hours")).toContain("checked");
    expect(input(render({ quiet_hours: { on: false, from: "22:00", to: "07:00" } }), "notice-quiet-hours")).not.toContain("checked");

    for (const locale of ["si", "ta"] as const) {
      const local = render({}, false, locale);
      expect(local).toContain(getDictionary(locale).notificationSettings.quietTitle);
      expect(local).not.toContain("{from}");
      expect(local).not.toContain("Quiet at night");
    }
  });

  it("holds every switch while a change is being saved", () => {
    const html = render({}, true);
    for (const id of ["notice-ads-email", "notice-ads-push", "notice-messages-push", "notice-quiet-hours"]) expect(input(html, id)).toContain("disabled");
  });

  it("has every text in Sinhala and Tamil, and the marketing switch for devices", () => {
    for (const locale of ["si", "ta"] as const) {
      const t = getDictionary(locale);
      expect(Object.keys(t.notificationSettings)).toEqual(Object.keys(getDictionary("en").notificationSettings));
      expect(t.account.privacy.push).not.toBe(getDictionary("en").account.privacy.push);
      expect(t.notificationSettings.quiet).toContain("{from}");
      expect(t.notificationSettings.quiet).toContain("{to}");
    }
  });
});
