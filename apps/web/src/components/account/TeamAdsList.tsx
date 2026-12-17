"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { CheckboxField, TextField } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { Sheet } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPrice } from "@/i18n/format";
import { parsePrice } from "@/i18n/price";
import { daysLeft } from "@/lib/ads/days";
import { formatPriceFor, type PeriodWords } from "@/lib/ads/price";
import { adPath } from "@/lib/ads/url";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import { TEAM_AD_FLAG_SWITCHES, TEAM_AD_MOVES, type TeamAd, type TeamAdFlagSwitch, type TeamAdMove, type TeamAdOutcome } from "@/lib/api/teamAds";

export type TeamAdsText = Dictionary["account"]["business"]["ads"] & {
  statuses: Dictionary["account"]["myAds"]["statuses"];
  daysLeft: string;
  held: string;
  per: PeriodWords;
  priceHint: string;
  pricePreview: string;
  priceUnreadable: string;
  confirmPrice: string;
  network: string;
  unknown: string;
};

/** What one change did: how many ads changed, and each one that did not, with why. */
type Result = { changed: number; failures: { id: string; title: string; message: string }[] };

/** The items in parts of at most `size`: one change may name only so many ads (meta.bulk_max). */
export function inParts<T>(items: T[], size: number): T[][] {
  const step = Math.max(1, size);
  const parts: T[][] = [];
  for (let start = 0; start < items.length; start += step) parts.push(items.slice(start, start + step));
  return parts;
}

/** The ads a switch would change (K-5-07): those that allow it and are not already so. */
export function flagTargets(ads: TeamAd[], name: TeamAdFlagSwitch): TeamAd[] {
  return ads.filter((ad) => ad.actions[name.flag] && ad[name.flag] !== name.on);
}

/**
 * The team's ads with their tools (K-5-05, BIZ-06; 09 §5.10): a box to choose each ad (or all on
 * the page), then one bar of what the chosen ads allow, each button saying how many it applies
 * to: pause, put back on the site, mark sold (after a question: it cannot be undone), renew free,
 * and new prices in a sheet; and (K-5-07) mark them reserved or available, and have them renew by
 * themselves or not. Each ad changes on its own; the page says which did not, and why.
 */
export function TeamAdsList({ ads, bulkMax, locale, now, t }: { ads: TeamAd[]; bulkMax: number; locale: Locale; now: string; t: TeamAdsText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [chosen, setChosen] = useState<ReadonlySet<string>>(new Set());
  const [busy, setBusy] = useState(false);
  const [askingSold, setAskingSold] = useState(false);
  const [result, setResult] = useState<Result | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [pricing, setPricing] = useState<TeamAd[] | null>(null);

  // The chosen ads still on this page: after a change the list is read again.
  const picked = ads.filter((ad) => chosen.has(ad.id));
  const allows = (action: TeamAdMove | "price") => picked.filter((ad) => ad.actions[action]);
  const switches = (name: TeamAdFlagSwitch) => flagTargets(picked, name);

  function toggle(id: string) {
    setChosen((current) => {
      const next = new Set(current);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  /** Shows what a change did, and keeps chosen only the ads it could not change; `allDone` is the toast when every ad changed. */
  function report(outcomes: TeamAdOutcome[], targets: TeamAd[], allDone?: string) {
    const titles = new Map(targets.map((ad) => [ad.id, ad.title]));
    const failures = outcomes.filter((outcome) => !outcome.done).map((outcome) => ({ id: outcome.id, title: titles.get(outcome.id) ?? outcome.id, message: outcome.error?.message ?? t.unknown }));
    const changed = outcomes.length - failures.length;
    setResult({ changed, failures });
    if (changed > 0) toast(failures.length === 0 && allDone ? allDone : fill(t.changed, { count: changed }), "success");
    setChosen(new Set(failures.map((failure) => failure.id)));
  }

  async function move(name: TeamAdMove) {
    await send(allows(name), (ads) => api.POST("/me/business/ads/moves", { body: { move: name, ads } }));
  }

  async function flag(name: TeamAdFlagSwitch) {
    await send(switches(name), (ads) => api.POST("/me/business/ads/flags", { body: { flag: name.flag, on: name.on, ads } }));
  }

  /** Sends a change for the targets, in parts of at most bulkMax, and shows what it did. */
  async function send(targets: TeamAd[], request: (ads: string[]) => Promise<{ data?: { data: TeamAdOutcome[] }; error?: unknown }>) {
    if (targets.length === 0) return;
    setBusy(true);
    setProblem(null);
    setResult(null);
    const outcomes: TeamAdOutcome[] = [];
    try {
      for (const part of inParts(targets, bulkMax)) {
        const { data, error } = await request(part.map((ad) => ad.id));
        if (!data) {
          setProblem(isApiError(error) ? error.error.message : t.unknown);
          break;
        }
        outcomes.push(...data.data);
      }
    } catch {
      setProblem(t.network);
    }
    setAskingSold(false);
    if (outcomes.length > 0) {
      report(outcomes, targets);
      router.refresh();
    }
    setBusy(false);
  }

  const label: Record<TeamAdMove, string> = { pause: t.pause, resume: t.resume, sold: t.sold, renew: t.renew };
  const switchLabel = (name: TeamAdFlagSwitch) => (name.flag === "reserved" ? (name.on ? t.reserve : t.available) : name.on ? t.autoRenewOn : t.autoRenewOff);
  const priceable = allows("price");

  return (
    <div className="space-y-3">
      <section aria-label={t.bar} className="space-y-3 rounded-xl border border-line p-3">
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="ghost" size="sm" disabled={busy} onClick={() => setChosen(new Set(ads.map((ad) => ad.id)))}>
            {t.choosePage}
          </Button>
          {picked.length > 0 ? (
            <Button variant="ghost" size="sm" disabled={busy} onClick={() => setChosen(new Set())}>
              {t.chooseNone}
            </Button>
          ) : null}
          <p className="ms-auto text-sm font-semibold" aria-live="polite">
            {fill(t.chosen, { count: picked.length })}
          </p>
        </div>

        {picked.length === 0 ? (
          <p className="text-sm text-muted">{t.hint}</p>
        ) : askingSold ? (
          <div className="space-y-2 rounded-xl border border-danger p-3" role="group" aria-label={fill(t.sold, { count: allows("sold").length })}>
            <p className="text-sm">{fill(t.soldQuestion, { count: allows("sold").length })}</p>
            <div className="flex flex-wrap gap-2">
              <Button variant="danger" size="sm" busy={busy} onClick={() => void move("sold")}>
                {busy ? t.working : t.soldConfirm}
              </Button>
              <Button variant="ghost" size="sm" disabled={busy} onClick={() => setAskingSold(false)}>
                {t.cancel}
              </Button>
            </div>
          </div>
        ) : (
          <div className="flex flex-wrap gap-2">
            {TEAM_AD_MOVES.map((name) => {
              const count = allows(name).length;
              if (count === 0) return null;
              return (
                <Button key={name} variant={name === "renew" ? "primary" : "secondary"} size="sm" busy={busy} onClick={() => (name === "sold" ? setAskingSold(true) : void move(name))}>
                  {fill(label[name], { count })}
                </Button>
              );
            })}
            {priceable.length > 0 ? (
              <Button variant="secondary" size="sm" disabled={busy} onClick={() => setPricing(priceable)}>
                {fill(t.price, { count: priceable.length })}
              </Button>
            ) : null}
            {TEAM_AD_FLAG_SWITCHES.map((name) => {
              const count = switches(name).length;
              if (count === 0) return null;
              return (
                <Button key={`${name.flag}-${name.on}`} variant="secondary" size="sm" busy={busy} onClick={() => void flag(name)}>
                  {fill(switchLabel(name), { count })}
                </Button>
              );
            })}
          </div>
        )}

        {problem ? (
          <Banner tone="danger" role="alert">
            {problem}
          </Banner>
        ) : null}
        {result && result.failures.length > 0 ? (
          <Banner tone="caution" role="alert">
            {result.changed > 0 ? <p>{fill(t.changed, { count: result.changed })}</p> : null}
            <p className="font-semibold">{fill(t.notChanged, { count: result.failures.length })}</p>
            <ul className="list-disc ps-5">
              {result.failures.map((failure) => (
                <li key={failure.id}>
                  <span className="break-words">{failure.title}</span>
                  {`: ${failure.message}`}
                </li>
              ))}
            </ul>
          </Banner>
        ) : null}
      </section>

      <ul className="divide-y divide-line rounded-xl border border-line" aria-label={t.list}>
        {ads.map((ad) => (
          <AdRow key={ad.id} ad={ad} chosen={chosen.has(ad.id)} onToggle={() => toggle(ad.id)} locale={locale} now={now} t={t} />
        ))}
      </ul>

      {pricing ? (
        <PriceSheet
          ads={pricing}
          bulkMax={bulkMax}
          locale={locale}
          t={t}
          onClose={() => setPricing(null)}
          onSaved={(outcomes, targets) => {
            report(outcomes, targets, t.prices.saved);
            router.refresh();
          }}
        />
      ) : null}
    </div>
  );
}

function AdRow({ ad, chosen, onToggle, locale, now, t }: { ad: TeamAd; chosen: boolean; onToggle: () => void; locale: Locale; now: string; t: TeamAdsText }) {
  const whose = ad.seller ? (ad.seller.you ? t.yourAd : fill(t.adOf, { name: ad.seller.name ?? t.unnamed })) : null;
  const category = ad.category.path[ad.category.path.length - 1];

  return (
    <li className="flex gap-3 p-3">
      <label className="-m-2 flex size-11 shrink-0 cursor-pointer items-center justify-center">
        <input type="checkbox" checked={chosen} onChange={onToggle} aria-label={fill(t.choose, { title: ad.title })} className="size-5 accent-primary" />
      </label>
      {ad.cover_url ? (
        // A link from the API or the storage: not for Next.js's image optimiser.
        // eslint-disable-next-line @next/next/no-img-element
        <img src={ad.cover_url} alt="" width={64} height={48} loading="lazy" className="h-12 w-16 shrink-0 rounded-lg bg-surface object-cover" />
      ) : (
        <span className="flex h-12 w-16 shrink-0 items-center justify-center rounded-lg bg-surface text-muted">
          <Icon name="image" />
        </span>
      )}
      <div className="min-w-0 flex-1 space-y-1">
        <p>
          {ad.shown ? (
            <Link href={adPath(locale, ad.slug, ad.id)} className="break-words font-semibold text-primary underline" lang={ad.text_lang ?? undefined}>
              {ad.title}
            </Link>
          ) : (
            <span className="break-words font-semibold" lang={ad.text_lang ?? undefined}>
              {ad.title}
            </span>
          )}
        </p>
        <p className="font-bold">{ad.price ? formatPriceFor({ ...ad.price, period: ad.price_period }, locale, t.per) : <span className="font-normal text-muted">{t.noPrice}</span>}</p>
        <p className="text-sm text-muted">
          {t.statuses[ad.status]}
          {ad.status === "live" && ad.expires_at ? ` · ${fill(t.daysLeft, { days: daysLeft(ad.expires_at, new Date(now)) })}` : ""}
          {ad.held ? ` · ${t.held}` : ""}
          {ad.reserved ? ` · ${t.reservedTag}` : ""}
          {ad.auto_renew && ad.status === "live" ? ` · ${t.autoRenewTag}` : ""}
        </p>
        <p className="text-sm text-muted">{[category, whose].filter(Boolean).join(" · ")}</p>
      </div>
    </li>
  );
}

/**
 * New prices for the chosen live and paused ads: a field each, filled with its price, read as typed
 * ("48.5 lakhs") with the amount shown back. Only the prices changed are sent. A price the API
 * finds unusual for its category waits for "Yes, this price is right"; the rest are saved, and
 * the sheet keeps only the ads still to fix.
 */
function PriceSheet({
  ads,
  bulkMax,
  locale,
  t,
  onClose,
  onSaved,
}: {
  ads: TeamAd[];
  bulkMax: number;
  locale: Locale;
  t: TeamAdsText;
  onClose: () => void;
  onSaved: (outcomes: TeamAdOutcome[], targets: TeamAd[]) => void;
}) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const original = useMemo(() => Object.fromEntries(ads.map((ad) => [ad.id, ad.price ? String(ad.price.amount_minor / 100) : ""])), [ads]);
  const [rows, setRows] = useState<TeamAd[]>(ads);
  const [values, setValues] = useState<Record<string, string>>(original);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [unusual, setUnusual] = useState<Record<string, boolean>>({});
  const [confirmed, setConfirmed] = useState<Record<string, boolean>>({});
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const p = t.prices;

  async function save() {
    const changed = rows.filter((ad) => (values[ad.id] ?? "").trim() !== original[ad.id] || unusual[ad.id]);
    if (changed.length === 0) {
      setProblem(p.nothing);
      return;
    }
    setBusy(true);
    setProblem(null);
    const outcomes: TeamAdOutcome[] = [];
    let stopped = false;
    try {
      for (const part of inParts(changed, bulkMax)) {
        const prices = part.map((ad) => {
          const typed = (values[ad.id] ?? "").trim();
          return { ad: ad.id, price: typed === "" ? null : typed, ...(confirmed[ad.id] ? { confirmed: true } : {}) };
        });
        const { data, error } = await api.POST("/me/business/ads/prices", { body: { prices } });
        if (!data) {
          setProblem(isApiError(error) ? error.error.message : t.unknown);
          stopped = true;
          break;
        }
        outcomes.push(...data.data);
      }
    } catch {
      setProblem(t.network);
      stopped = true;
    }
    if (outcomes.length > 0) {
      const failed = outcomes.filter((outcome) => !outcome.done);
      const done = new Set(outcomes.filter((outcome) => outcome.done).map((outcome) => outcome.id));
      setErrors(Object.fromEntries(failed.map((outcome) => [outcome.id, outcome.error?.message ?? t.unknown])));
      setUnusual(Object.fromEntries(failed.filter((outcome) => outcome.error?.code === "price_unusual").map((outcome) => [outcome.id, true])));
      setRows((current) => current.filter((ad) => !done.has(ad.id)));
      onSaved(outcomes, changed);
      if (failed.length === 0 && !stopped) {
        onClose();
        return;
      }
    }
    setBusy(false);
  }

  return (
    <Sheet open onClose={onClose} title={p.title} closeLabel={p.close}>
      <form
        noValidate
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          if (!busy) void save();
        }}
      >
        <p className="text-sm text-muted">{p.intro}</p>
        {rows.map((ad) => {
          const value = values[ad.id] ?? "";
          const rupees = value.trim() === "" ? null : parsePrice(value);
          return (
            <div key={ad.id} className="space-y-2">
              <TextField
                id={`team-price-${ad.id}`}
                label={fill(p.of, { title: ad.title })}
                hint={rupees !== null ? fill(t.pricePreview, { price: formatPrice(rupees * 100, locale) }) : value.trim() !== "" ? t.priceUnreadable : t.priceHint}
                error={errors[ad.id]}
                inputMode="text"
                autoComplete="off"
                value={value}
                onChange={(event) => {
                  setValues((current) => ({ ...current, [ad.id]: event.target.value }));
                  setConfirmed((current) => ({ ...current, [ad.id]: false }));
                }}
              />
              {unusual[ad.id] ? (
                <CheckboxField
                  id={`team-price-confirm-${ad.id}`}
                  label={t.confirmPrice}
                  checked={confirmed[ad.id] ?? false}
                  onChange={(event) => setConfirmed((current) => ({ ...current, [ad.id]: event.target.checked }))}
                />
              ) : null}
            </div>
          );
        })}
        {problem ? (
          <Banner tone="danger" role="alert">
            {problem}
          </Banner>
        ) : null}
        <Button type="submit" block busy={busy}>
          {busy ? p.saving : p.save}
        </Button>
      </form>
    </Sheet>
  );
}
