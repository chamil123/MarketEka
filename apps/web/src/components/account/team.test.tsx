import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { audit } from "@/lib/a11y/audit";
import type { ReceivedInvitation, Team } from "@/lib/api/business";
import { Membership } from "./BusinessStatus";
import { InvitationAnswers } from "./Team";
import { TeamScreen } from "./TeamArea";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined, push: () => undefined }) }));

const OWNER = "01M8OWNER00000000000000000";

/** As React writes text into HTML. */
const escaped = (text: string) => text.replaceAll("'", "&#x27;");

const roles: Team["roles"] = [
  { value: "owner", label: "Owner", help: "Runs the business." },
  { value: "manager", label: "Manager", help: "Sells for the business; no billing." },
  { value: "agent", label: "Agent", help: "Sells for the business; their own ads." },
];

const team: Team = {
  business: { id: "01M8BUSINESS00000000000000", name: "Lanka Motors", verified: true, shop: OWNER },
  role: "owner",
  role_label: "Owner",
  can_manage: true,
  can_invite: true,
  members: [
    { id: OWNER, name: "Nimal Perera", phone: "077 ••• 4567", role: "owner", role_label: "Owner", joined_at: "2026-12-01T04:00:00Z", you: true },
    { id: "01M8MANAGER000000000000000", name: "Kamal Silva", phone: "077 ••• 2222", role: "manager", role_label: "Manager", joined_at: "2026-12-05T04:00:00Z", you: false },
    { id: "01M8AGENT00000000000000000", name: null, phone: "071 ••• 3333", role: "agent", role_label: "Agent", joined_at: "2026-12-06T04:00:00Z", you: false },
  ],
  invitations: [{ id: "01M8INVITE0000000000000000", phone: "075 ••• 5555", role: "agent", role_label: "Agent", sent_at: "2026-12-10T04:00:00Z", expires_at: "2026-12-17T04:00:00Z" }],
  roles,
  max_members: 10,
  invitation_days: 7,
};

const agentView: Team = {
  ...team,
  role: "agent",
  role_label: "Agent",
  can_manage: false,
  can_invite: false,
  members: team.members.map((member) => ({ ...member, you: member.role === "agent" })),
  invitations: [],
};

const screen = (value: Parameters<typeof TeamScreen>[0]["answer"], locale: (typeof LOCALES)[number] = "en") =>
  renderToStaticMarkup(<TeamScreen answer={value} locale={locale} t={getDictionary(locale)} />);

describe("a business's team (K-5-02)", () => {
  it("lets the owner give roles, remove people, invite by number and cancel invitations, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const s = t.account.business.team;
      const html = screen({ status: "ok", team }, locale);

      // Everyone, with a masked number only.
      expect(html).toContain("Nimal Perera");
      expect(html).toContain("077 ••• 4567");
      expect(html).toContain(s.unnamed);
      expect(html).toContain(fill(s.joined, { date: formatDate("2026-12-05T04:00:00Z", locale) }));
      // The others' roles can be changed and they can be removed; the owner's cannot.
      expect(html).toContain(fill(s.roleOf, { name: "Kamal Silva" }));
      expect(html).toContain(fill(s.roleOf, { name: s.unnamed }));
      expect(html).not.toContain(fill(s.roleOf, { name: "Nimal Perera" }));
      expect(html.split(`>${s.remove}</button>`).length - 1).toBe(2);
      expect(html).toContain('<option value="manager" selected="">Manager</option>');
      expect(html).not.toContain('<option value="owner"');
      // The invitation form, and what the role chosen may do.
      expect(html).toContain('id="team-phone"');
      expect(html).toContain('type="tel"');
      expect(html).toContain(fill(s.invite.intro, { days: 7 }));
      expect(html).toContain("Sells for the business; their own ads.");
      // The invitation waiting, by masked number, with the way to cancel it.
      expect(html).toContain("075 ••• 5555");
      expect(html).toContain(fill(s.waiting.until, { date: formatDate("2026-12-17T04:00:00Z", locale) }));
      expect(html).toContain(s.waiting.cancel);
      // The owner stays: no "Leave".
      expect(html).not.toContain(escaped(s.leaveIntro));
      expect(html).toContain(`href="/${locale}/shop/${OWNER}"`);
      expect(audit(html)).toEqual([]);
    }
  });

  it("says why the owner cannot invite: a full team, or a business not yet verified", () => {
    const t = getDictionary("si");
    const full = screen({ status: "ok", team: { ...team, can_invite: false, max_members: 3 } }, "si");
    expect(full).toContain(fill(t.account.business.team.invite.full, { max: 3 }));
    expect(full).not.toContain('id="team-phone"');

    const pending = screen({ status: "ok", team: { ...team, can_invite: false, business: { ...team.business, verified: false, shop: null }, members: [team.members[0]], invitations: [] } }, "si");
    expect(pending).toContain(t.account.business.team.invite.notVerified);
    expect(pending).toContain(t.account.business.team.waiting.none);
    expect(pending).not.toContain("/shop/");
  });

  it("shows a team member the business, their role and the team, with a way to leave, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const s = t.account.business.team;
      const html = screen({ status: "ok", team: agentView }, locale);

      expect(html).toContain("Lanka Motors");
      expect(html).toContain(t.ad.verifiedBusiness);
      expect(html).toContain(s.yourRole);
      expect(html).toContain("Kamal Silva");
      expect(html).toContain(s.leave);
      expect(html).toContain(escaped(s.leaveIntro));
      expect(html).toContain(t.account.business.invitations.shop);
      // Nothing to manage.
      expect(html).not.toContain("<select");
      expect(html).not.toContain('id="team-phone"');
      expect(html).not.toContain(s.waiting.title);
      expect(html).not.toContain(`>${s.remove}</button>`);
      expect(audit(html)).toEqual([]);
    }
  });

  it("asks a guest to sign in, and sends a member without a team to the business account", () => {
    const t = getDictionary("ta");
    const guest = screen({ status: "guest" }, "ta");
    expect(guest).toContain(t.account.business.team.guest);
    expect(guest).toContain("/ta/sign-in");

    const none = screen({ status: "none" }, "ta");
    expect(none).toContain(t.account.business.team.none);
    expect(none).toContain('href="/ta/account/business"');

    expect(screen({ status: "closed" }, "ta")).toContain(t.account.business.closed);
    expect(screen({ status: "unavailable" }, "ta")).toContain(t.account.business.unavailable);
  });
});

describe("invitations to a team (K-5-02)", () => {
  const invitation: ReceivedInvitation = {
    id: "01M8INVITE0000000000000000",
    business: "Lanka Motors",
    shop: OWNER,
    role: "manager",
    role_label: "Manager",
    role_help: "Sells for the business; no billing.",
    phone: "077 ••• 2222",
    sent_at: "2026-12-10T04:00:00Z",
    expires_at: "2026-12-17T04:00:00Z",
  };
  const answers = (locale: (typeof LOCALES)[number], canAccept = true) => {
    const t = getDictionary(locale);
    return renderToStaticMarkup(
      <InvitationAnswers locale={locale} invitations={[invitation]} canAccept={canAccept} t={{ ...t.account.business.invitations, network: t.errors.network, unknown: t.errors.unknown }} />,
    );
  };

  it("names the business, the role and what it may do, the number it went to and until when it waits, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const s = t.account.business.invitations;
      const html = answers(locale);

      expect(html).toContain("Lanka Motors");
      expect(html).toContain("Manager");
      expect(html).toContain("Sells for the business; no billing.");
      expect(html).toContain(fill(s.sentTo, { phone: "077 ••• 2222" }));
      expect(html).toContain(fill(s.until, { date: formatDate("2026-12-17T04:00:00Z", locale) }));
      expect(html).toContain(`href="/${locale}/shop/${OWNER}"`);
      expect(html).toContain(s.accept);
      expect(html).toContain(s.decline);
      expect(html).not.toContain(s.busy);
      expect(audit(html)).toEqual([]);
    }
  });

  it("asks a member who already belongs to a business to leave it before accepting", () => {
    const t = getDictionary("en");
    const html = answers("en", false);

    expect(html).toContain(t.account.business.invitations.busy);
    expect(html).toMatch(new RegExp(`<button[^>]*disabled=""[^>]*>(?:(?!</button>).)*${t.account.business.invitations.accept}</button>`));
  });

  it("shows a team member, on the business account, whose team they are in and their role", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const html = renderToStaticMarkup(<Membership membership={{ business: "Lanka Motors", verified: true, role: "agent", role_label: "Agent" }} locale={locale} t={t} />);

      expect(html).toContain(t.account.business.member.title);
      expect(html).toContain("Lanka Motors");
      expect(html).toContain(t.ad.verifiedBusiness);
      expect(html).toContain("Agent");
      expect(html).toContain(`href="/${locale}/account/business/team"`);
      expect(audit(html)).toEqual([]);
    }
  });
});
