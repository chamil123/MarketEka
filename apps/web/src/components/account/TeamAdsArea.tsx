import Link from "next/link";
import { Banner } from "@/components/ui/Banner";
import { Button, ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/Feedback";
import { SelectField, TextField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { formatCount } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { getTeamAds, TEAM_AD_STATUSES, type TeamAdFilters, type TeamAdsAnswer, type TeamAdsPage } from "@/lib/api/business";
import { signInPath } from "@/lib/auth/redirect";
import { FilterLink, FilterRow } from "./FilterLinks";
import { TeamAdsList, type TeamAdsText } from "./TeamAdsList";

type Text = Dictionary["account"]["business"]["ads"];

const PATH = "/account/business/ads";

/** The team's ads' address: /{lang}/account/business/ads, with its filters and page in the query. */
export function teamAdsHref(locale: Locale, filters: TeamAdFilters): string {
  const query = new URLSearchParams(
    Object.entries(filters)
      .filter(([, value]) => value !== undefined && value !== "" && !(typeof value === "number" && value <= 1))
      .map(([key, value]) => [key, String(value)]),
  ).toString();
  return `${localePath(locale, PATH)}${query ? `?${query}` : ""}`;
}

/** Reads the ads the member manages (the session's), then draws them. Render inside <Suspense>. */
export async function TeamAdsArea({ locale, t, filters }: { locale: Locale; t: Dictionary; filters: TeamAdFilters }) {
  const answer = await getTeamAds(locale, filters);
  return <TeamAdsScreen answer={answer} filters={filters} locale={locale} t={t} now={new Date()} />;
}

/**
 * The team's ads (K-5-05, BIZ-06; 09 §5.10 "Ads"): who the member manages ads for, the filters
 * (status with counts; category, whose ads and words in the title in a small form), then the list,
 * where the member chooses ads and changes them together: pause, put back, mark sold, renew, new
 * prices. The owner and managers see the whole team's ads, an agent their own.
 */
export function TeamAdsScreen({ answer, filters, locale, t, now }: { answer: TeamAdsAnswer; filters: TeamAdFilters; locale: Locale; t: Dictionary; now: Date }) {
  const a = t.account.business.ads;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{a.guest}</p>
        <ButtonLink href={signInPath(locale, teamAdsHref(locale, {}))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status === "none" || answer.status === "notVerified") {
    return (
      <Card className="space-y-4">
        <p>{answer.status === "none" ? a.none : a.notVerified}</p>
        <ButtonLink href={localePath(locale, "/account/business")} variant="secondary" block>
          {a.account}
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

  const { data: ads, meta } = answer.ads;
  const filtered = Object.keys(filters).some((key) => key !== "page");
  const text: TeamAdsText = {
    ...a,
    statuses: t.account.myAds.statuses,
    daysLeft: t.account.myAds.daysLeft,
    held: t.account.myAds.held,
    per: t.ad.per,
    priceHint: t.post.details.priceHint,
    pricePreview: t.post.details.pricePreview,
    priceUnreadable: t.post.details.priceUnreadable,
    confirmPrice: t.post.details.confirmPrice,
    network: t.errors.network,
    unknown: t.errors.unknown,
  };

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted">{meta.whole_team ? a.wholeTeam : a.agentNote}</p>
      <p className="text-sm text-muted">{a.autoRenewNote}</p>
      <Filters locale={locale} filters={filters} meta={meta} t={a} names={t.account.myAds.statuses} />

      {ads.length === 0 ? (
        <EmptyState
          title={filtered ? a.emptyFilter : a.empty}
          action={
            filtered ? (
              <Link href={teamAdsHref(locale, {})} className="inline-flex min-h-11 items-center text-primary underline">
                {a.clear}
              </Link>
            ) : undefined
          }
        />
      ) : (
        // A new filter or page starts a new choice; the list read again after a change keeps it.
        <TeamAdsList key={teamAdsHref(locale, filters)} ads={ads} bulkMax={meta.bulk_max} locale={locale} now={now.toISOString()} t={text} />
      )}

      {meta.last_page > 1 ? (
        <nav className="flex justify-between text-sm" aria-label={a.pages}>
          {meta.page > 1 ? (
            <Link href={teamAdsHref(locale, { ...filters, page: meta.page - 1 })} className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.previous}
            </Link>
          ) : (
            <span />
          )}
          {meta.page < meta.last_page ? (
            <Link href={teamAdsHref(locale, { ...filters, page: meta.page + 1 })} className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.next}
            </Link>
          ) : null}
        </nav>
      ) : null}
    </div>
  );
}

/**
 * The filters: the statuses as chips with their counts; the category, whose ads (for the owner and
 * managers) and words in the title as a small form that keeps the chosen status. Works without
 * script: the form is an ordinary GET of this page.
 */
function Filters({ locale, filters, meta, t, names }: { locale: Locale; filters: TeamAdFilters; meta: TeamAdsPage["meta"]; t: Text; names: Dictionary["account"]["myAds"]["statuses"] }) {
  const base: TeamAdFilters = { ...filters, page: undefined };
  const statuses = [{ value: undefined, count: meta.counts.all }, ...TEAM_AD_STATUSES.map((status) => ({ value: status, count: meta.counts[status] }))].filter(
    // Statuses no ad has are left out, unless chosen.
    (item) => item.value === undefined || item.count > 0 || filters.status === item.value,
  );
  const people = meta.whole_team && meta.team.length > 1;
  const narrowed = Boolean(filters.category || filters.member || filters.q);

  return (
    <div className="space-y-3">
      <FilterRow label={t.statusLabel}>
        {statuses.map((item) => (
          <FilterLink key={item.value ?? "all"} href={teamAdsHref(locale, { ...base, status: item.value })} current={filters.status === item.value}>
            {`${item.value ? names[item.value] : t.all} ${formatCount(item.count)}`}
          </FilterLink>
        ))}
      </FilterRow>

      <form action={localePath(locale, PATH)} method="get" role="search" aria-label={t.filters} className="grid gap-3 sm:grid-cols-2">
        {filters.status ? <input type="hidden" name="status" value={filters.status} /> : null}
        {meta.categories.length > 1 ? (
          <SelectField id="team-ads-category" name="category" label={t.category} defaultValue={filters.category ?? ""}>
            <option value="">{t.anyCategory}</option>
            {meta.categories.map((category) => (
              <option key={category.slug} value={category.slug}>
                {category.name}
              </option>
            ))}
          </SelectField>
        ) : null}
        {people ? (
          <SelectField id="team-ads-member" name="member" label={t.member} defaultValue={filters.member ?? ""}>
            <option value="">{t.everyone}</option>
            {meta.team.map((member) => (
              <option key={member.id} value={member.id}>
                {`${member.name ?? t.unnamed}${member.you ? ` (${t.you})` : ""} · ${member.role_label}`}
              </option>
            ))}
          </SelectField>
        ) : null}
        <TextField id="team-ads-q" name="q" type="search" label={t.words} defaultValue={filters.q ?? ""} maxLength={100} autoComplete="off" className="sm:col-span-2" />
        <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
          <Button type="submit" variant="secondary">
            {t.show}
          </Button>
          {narrowed ? (
            <Link href={teamAdsHref(locale, { status: filters.status })} className="inline-flex min-h-11 items-center text-sm text-primary underline">
              {t.clear}
            </Link>
          ) : null}
        </div>
      </form>
    </div>
  );
}
