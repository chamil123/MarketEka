import Link from "next/link";
import type { ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/Feedback";
import { Icon, type IconName } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount, formatRelative } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { adPath } from "@/lib/ads/url";
import { getLeads, LEAD_SOURCES, LEAD_STATUSES, type Lead, type LeadFilters, type LeadsAnswer, type LeadsPage, type LeadSource, type LeadSummary } from "@/lib/api/business";
import { signInPath } from "@/lib/auth/redirect";
import { FilterLink, FilterRow } from "./FilterLinks";
import { LeadActions, type LeadsText } from "./LeadActions";

type Text = Dictionary["account"]["business"]["leads"];

const SOURCE_ICONS: Record<LeadSource, IconName> = { chat: "chat", phone: "phone", whatsapp: "phone" };

/** The lead inbox's address: /{lang}/account/business/leads, with its filters and page in the query. */
export function leadsHref(locale: Locale, filters: LeadFilters): string {
  const query = new URLSearchParams(
    Object.entries(filters)
      .filter(([, value]) => value !== undefined && !(typeof value === "number" && value <= 1))
      .map(([key, value]) => [key, String(value)]),
  ).toString();
  return `${localePath(locale, "/account/business/leads")}${query ? `?${query}` : ""}`;
}

/** A time to a first answer, as people say it: "25 min", "3 h", "2 days". */
export function responseTime(seconds: number, t: Pick<Text, "minutes" | "hours" | "days">): string {
  const minutes = Math.max(1, Math.round(seconds / 60));
  if (minutes < 60) return fill(t.minutes, { count: minutes });
  const hours = Math.round(minutes / 60);
  if (hours < 48) return fill(t.hours, { count: hours });
  return fill(t.days, { count: Math.round(hours / 24) });
}

/** Reads the member's lead inbox (the session's), then draws it. Render inside <Suspense>. */
export async function LeadsArea({ locale, t, filters }: { locale: Locale; t: Dictionary; filters: LeadFilters }) {
  const answer = await getLeads(locale, filters);
  return <LeadsScreen answer={answer} filters={filters} locale={locale} t={t} now={new Date()} />;
}

/**
 * The lead inbox (K-5-04, BIZ-05; 09 §5.10): the overview, the filters (status, how the buyer got
 * in touch, who answers, one ad), then a row per lead: the ad, the buyer by the name they chose,
 * how and when they got in touch (an icon with its word each), the last contact, whether they
 * wait for an answer (and for over an hour), the status and who answers. Each row opens the chat;
 * those who may, change the status and give the lead to someone.
 */
export function LeadsScreen({ answer, filters, locale, t, now }: { answer: LeadsAnswer; filters: LeadFilters; locale: Locale; t: Dictionary; now: Date }) {
  const l = t.account.business.leads;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{l.guest}</p>
        <ButtonLink href={signInPath(locale, leadsHref(locale, {}))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status === "none" || answer.status === "notVerified") {
    return (
      <Card className="space-y-4">
        <p>{answer.status === "none" ? l.none : l.notVerified}</p>
        <ButtonLink href={localePath(locale, "/account/business")} variant="secondary" block>
          {l.account}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "closed" ? t.account.business.closed : t.account.business.unavailable}
      </Banner>
    );
  }

  const { data: leads, meta } = answer.leads;
  const text: LeadsText = { ...l, network: t.errors.network, unknown: t.errors.unknown };
  const filtered = Object.keys(filters).some((key) => key !== "page");

  return (
    <div className="space-y-4">
      <LeadsOverview summary={meta.summary} t={l} />
      {meta.can_assign ? null : <p className="text-sm text-muted">{l.agentNote}</p>}
      <Filters locale={locale} filters={filters} meta={meta} t={l} />

      {leads.length === 0 ? (
        <EmptyState
          icon="user"
          title={filtered ? l.emptyFilter : l.empty}
          action={
            filtered ? (
              <Link href={leadsHref(locale, {})} className="inline-flex min-h-11 items-center text-primary underline">
                {l.all}
              </Link>
            ) : undefined
          }
        />
      ) : (
        <ul className="divide-y divide-line rounded-xl border border-line" aria-label={l.list}>
          {leads.map((lead) => (
            <LeadRow key={lead.id} lead={lead} locale={locale} now={now} meta={meta} t={text} />
          ))}
        </ul>
      )}

      {meta.last_page > 1 ? (
        <nav className="flex justify-between text-sm" aria-label={l.pages}>
          {meta.page > 1 ? (
            <Link href={leadsHref(locale, { ...filters, page: meta.page - 1 })} className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.previous}
            </Link>
          ) : (
            <span />
          )}
          {meta.page < meta.last_page ? (
            <Link href={leadsHref(locale, { ...filters, page: meta.page + 1 })} className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.next}
            </Link>
          ) : null}
        </nav>
      ) : null}
    </div>
  );
}

/**
 * The overview (09 §5.10 "Leads today: 7 · Unanswered: 2 (over 1 h) · Typical response: 25 min"):
 * on the lead inbox and on the business account page.
 */
export function LeadsOverview({ summary, t }: { summary: LeadSummary; t: Pick<Text, "overview" | "today" | "unanswered" | "overdue" | "response" | "responseNone" | "minutes" | "hours" | "days"> }) {
  return (
    <section aria-label={t.overview}>
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Figure label={t.today}>{formatCount(summary.today)}</Figure>
        <Figure label={t.unanswered}>
          <span>{formatCount(summary.unanswered)}</span>
          {summary.overdue > 0 ? (
            <span className="mt-1 block">
              <Badge tone="caution">{`${formatCount(summary.overdue)} · ${fill(t.overdue, { minutes: summary.unanswered_minutes })}`}</Badge>
            </span>
          ) : null}
        </Figure>
        <Figure label={t.response}>{summary.response_seconds === null ? <span className="text-base text-muted">{t.responseNone}</span> : responseTime(summary.response_seconds, t)}</Figure>
      </dl>
    </section>
  );
}

function Figure({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0 space-y-1 rounded-xl border border-line p-3">
      <dt className="text-sm text-muted">{label}</dt>
      <dd className="text-xl font-semibold">{children}</dd>
    </div>
  );
}

/** The filters, as links that keep the others: each group a row of chips, the chosen one marked. */
function Filters({ locale, filters, meta, t }: { locale: Locale; filters: LeadFilters; meta: LeadsPage["meta"]; t: Text }) {
  const base: LeadFilters = { ...filters, page: undefined };
  const statuses: { value: LeadFilters["status"]; label: string; count: number }[] = [
    { value: undefined, label: t.all, count: meta.counts.all },
    ...LEAD_STATUSES.map((status) => ({ value: status, label: t.statuses[status], count: meta.counts[status] })),
  ];
  const sources: { value: LeadFilters["source"]; label: string; icon?: IconName }[] = [
    { value: undefined, label: t.anyWay },
    ...LEAD_SOURCES.map((source) => ({ value: source, label: t.sources[source], icon: SOURCE_ICONS[source] })),
  ];
  const assignees: { value: string | undefined; label: string }[] = [
    { value: undefined, label: t.anyone },
    { value: "mine", label: t.mine },
    ...(meta.can_assign ? [{ value: "unassigned", label: t.noOne }] : []),
  ];

  return (
    <div className="space-y-2">
      <FilterRow label={t.statusLabel}>
        {statuses.map((item) => (
          <FilterLink key={item.value ?? "all"} href={leadsHref(locale, { ...base, status: item.value })} current={filters.status === item.value}>
            {`${item.label} ${formatCount(item.count)}`}
          </FilterLink>
        ))}
      </FilterRow>
      <FilterRow label={t.sourceLabel}>
        {sources.map((item) => (
          <FilterLink key={item.value ?? "any"} href={leadsHref(locale, { ...base, source: item.value })} current={filters.source === item.value} icon={item.icon}>
            {item.label}
          </FilterLink>
        ))}
      </FilterRow>
      <FilterRow label={t.assigneeLabel}>
        {assignees.map((item) => (
          <FilterLink key={item.value ?? "anyone"} href={leadsHref(locale, { ...base, assignee: item.value })} current={filters.assignee === item.value}>
            {item.label}
          </FilterLink>
        ))}
      </FilterRow>
      {filters.ad ? (
        <p className="flex flex-wrap items-center gap-2 text-sm">
          <span className="font-semibold">{t.onlyAd}</span>
          <Link href={leadsHref(locale, { ...base, ad: undefined })} className="inline-flex min-h-11 items-center text-primary underline">
            {t.allAds}
          </Link>
        </p>
      ) : null}
    </div>
  );
}

function LeadRow({ lead, locale, now, meta, t }: { lead: Lead; locale: Locale; now: Date; meta: LeadsPage["meta"]; t: LeadsText }) {
  const buyer = lead.buyer ?? t.member;
  const ad = lead.ad;

  return (
    <li className="space-y-3 p-3">
      <div className="flex gap-3">
        {ad?.photo ? (
          // A link from the API or the storage: not for Next.js's image optimiser.
          // eslint-disable-next-line @next/next/no-img-element
          <img src={ad.photo} alt="" width={64} height={48} loading="lazy" className="h-12 w-16 shrink-0 rounded-lg bg-surface object-cover" />
        ) : (
          <span className="flex h-12 w-16 shrink-0 items-center justify-center rounded-lg bg-surface text-muted">
            <Icon name="image" />
          </span>
        )}
        <div className="min-w-0 flex-1 space-y-1">
          <p className="flex flex-wrap items-center gap-2">
            <span className="break-words font-semibold">{buyer}</span>
            <Badge>{t.statuses[lead.status]}</Badge>
            {lead.unanswered ? <Badge tone="caution">{lead.overdue ? fill(t.late, { minutes: meta.summary.unanswered_minutes }) : t.waiting}</Badge> : null}
          </p>
          <p className="text-sm">
            {ad?.shown ? (
              <Link href={adPath(locale, ad.slug, ad.id)} className="break-words text-primary underline" lang={ad.text_lang ?? undefined}>
                {ad.title}
              </Link>
            ) : (
              <span className="break-words" lang={ad?.title ? (ad.text_lang ?? undefined) : undefined}>
                {ad?.title || t.adGone}
              </span>
            )}
            {lead.seller ? <span className="text-muted">{` · ${lead.seller.you ? t.yourAd : fill(t.adOf, { name: lead.seller.name ?? t.unnamed })}`}</span> : null}
          </p>
          <ul className="flex flex-wrap gap-x-3 gap-y-1 text-sm">
            {lead.sources.map((source) => (
              <li key={source.source} className="inline-flex items-center gap-1">
                <Icon name={SOURCE_ICONS[source.source]} className="size-4 text-muted" />
                <span>{t.sources[source.source]}</span>
                <span className="text-muted">{formatRelative(source.last_at, locale, now)}</span>
              </li>
            ))}
          </ul>
          <p className="text-sm text-muted">
            {fill(t.lastContact, { when: formatRelative(lead.last_activity_at, locale, now) })}
            {lead.assignee ? ` · ${lead.assignee.you ? t.givenToYou : fill(t.givenTo, { name: lead.assignee.name ?? t.unnamed })}` : null}
          </p>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        {lead.conversation ? (
          <ButtonLink href={localePath(locale, `/messages/${lead.conversation}`)} variant={lead.unanswered ? "primary" : "secondary"}>
            <Icon name="chat" />
            {t.openChat}
          </ButtonLink>
        ) : (
          <p className="text-sm text-muted">{t.noChat}</p>
        )}
        {ad ? (
          <Link href={leadsHref(locale, { ad: ad.id })} className="inline-flex min-h-11 items-center text-sm text-primary underline">
            {t.adLeads}
          </Link>
        ) : null}
      </div>

      <LeadActions locale={locale} lead={lead} team={meta.team} canAssign={meta.can_assign} t={t} />
    </li>
  );
}
