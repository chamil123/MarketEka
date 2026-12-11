"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { Chip } from "@/components/ui/Chip";
import { TextField } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import type { ReverifyText } from "@/components/account/Reverify";
import type { AdType, TopCategory } from "@/lib/api/posting";
import type { components, operations } from "@/lib/api/schema";
import { AddPhone } from "./AddPhone";

type Suggestion = components["schemas"]["CategorySuggestionResource"];
type Quote = operations["v1.listings.posting.quote"]["responses"][200]["content"]["application/json"]["data"];
type Choice = { slug: string; path: string[]; presets: Suggestion["presets"] };

type Text = Dictionary["post"] & { network: string; unknown: string; neverShare: string; phoneInvalid: string; verify: ReverifyText };

const SEARCH_DELAY_MS = 250;

/**
 * Step 1 of posting (K-2-02, 09 §5.5): type a word ("axio") or browse, then see, before anything
 * else is asked, that the ad is free, how long it runs and until when, and how it is checked
 * (LST-04). The API decides who may post where; its messages are shown as they are.
 */
export function CategoryPicker({ locale, tree, t }: { locale: Locale; tree: TopCategory[]; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();

  const [query, setQuery] = useState("");
  const [suggestions, setSuggestions] = useState<Suggestion[] | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const [choice, setChoice] = useState<Choice | null>(null);
  const [quote, setQuote] = useState<Quote | null>(null);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const q = query.trim();
    if (q.length < 2) {
      setSuggestions(null);
      return;
    }
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
      try {
        const { data } = await api.GET("/categories/suggest", { params: { query: { q } }, signal: controller.signal });
        if (data) setSuggestions(data.data);
      } catch {
        // A newer word replaced this one, or the network failed: the list stays as it was.
      }
    }, SEARCH_DELAY_MS);

    return () => {
      controller.abort();
      window.clearTimeout(timer);
    };
  }, [api, query]);

  async function choose(next: Choice, adType?: AdType) {
    setChoice(next);
    setQuote(null);
    setFailure(null);
    setBusy(true);
    try {
      const { data, error } = await api.GET("/posting/quote", { params: { query: { category: next.slug, ad_type: adType ?? null } } });
      if (data) setQuote(data.data);
      else setFailure(describeFailure(error, t.unknown));
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  async function start() {
    if (!choice || !quote) return;
    setBusy(true);
    setFailure(null);
    try {
      const presets = choice.presets.map(({ key, value }) => ({ key, value }));
      const { data, error } = await api.POST("/posting/drafts", { body: { category: choice.slug, ad_type: quote.ad_type as AdType, presets } });
      if (data) {
        router.push(localePath(locale, `/post/${data.data.id}/photos`));
        return;
      }
      setFailure(describeFailure(error, t.unknown));
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  if (choice) {
    const what = [...choice.path, ...choice.presets.map((preset) => preset.label)].join(" › ");
    return (
      <div className="space-y-4">
        <p className="text-sm text-muted">{t.chosen}</p>
        <p className="text-lg font-semibold">{what}</p>

        {failure ? (
          <Banner tone="danger" role="alert">
            {failure.message}
          </Banner>
        ) : null}

        {/* A member who signed up by email or Google has no number yet (K-1-12, FR-A3): add one here, then go on. */}
        {failure?.code === "phone_required" ? (
          <div className="space-y-3">
            <p>{t.needPhone}</p>
            <AddPhone locale={locale} t={{ ...t.place, neverShare: t.neverShare, phoneInvalid: t.phoneInvalid, network: t.network, unknown: t.unknown, verify: t.verify }} onAdded={() => void choose(choice)} onCancel={() => setChoice(null)} />
          </div>
        ) : null}

        {quote ? (
          <>
            {quote.ad_types.length > 1 ? (
              <fieldset className="space-y-2">
                <legend className="font-semibold">{t.adTypeLabel}</legend>
                <div className="flex flex-wrap gap-2">
                  {quote.ad_types.map((type) => (
                    <Chip key={type} selected={type === quote.ad_type} disabled={busy} onClick={() => void choose(choice, type)}>
                      {t.adTypes[type]}
                    </Chip>
                  ))}
                </div>
              </fieldset>
            ) : null}
            <Banner tone="success" title={t.free} role="status">
              <p>{fill(t.runs, { days: quote.lifetime_days, date: formatDate(quote.expires_on, locale) })}</p>
              <p>{quote.limit ? fill(t.limit, { used: quote.limit.used, max: quote.limit.max }) : t.noLimit}</p>
              <p>{quote.review === "always_manual" ? t.reviewManual : t.reviewRisk}</p>
            </Banner>
          </>
        ) : null}

        <div className="flex flex-col gap-2 sm:flex-row">
          <Button size="lg" busy={busy} disabled={!quote} onClick={() => void start()}>
            {busy ? t.starting : t.continue}
          </Button>
          <Button variant="ghost" disabled={busy} onClick={() => setChoice(null)}>
            {t.change}
          </Button>
        </div>
      </div>
    );
  }

  const top = tree.find((category) => category.slug === open) ?? null;

  return (
    <div className="space-y-6">
      <div className="space-y-3">
        <TextField
          id="post-search"
          type="search"
          label={t.searchLabel}
          hint={t.searchHint}
          autoComplete="off"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
        />
        {suggestions !== null ? (
          suggestions.length > 0 ? (
            <ul className="divide-y divide-line rounded-xl border border-line" aria-live="polite">
              {suggestions.map((suggestion) => (
                <li key={`${suggestion.category}-${suggestion.presets.map((p) => p.value).join("-")}`}>
                  <button
                    type="button"
                    onClick={() => void choose({ slug: suggestion.category, path: suggestion.path, presets: suggestion.presets })}
                    className="flex min-h-12 w-full items-center justify-between gap-3 px-3 py-2 text-left hover:bg-surface"
                  >
                    <span>
                      {suggestion.presets.length > 0 ? (
                        <span className="block font-semibold">{suggestion.presets.map((p) => p.label).join(" ")}</span>
                      ) : null}
                      <span className={suggestion.presets.length > 0 ? "block text-sm text-muted" : "block font-semibold"}>
                        {suggestion.path.join(" › ")}
                      </span>
                    </span>
                    <Icon name="chevronRight" className="size-5 text-muted" />
                  </button>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-muted" aria-live="polite">
              {t.noResults}
            </p>
          )
        ) : null}
      </div>

      <section className="space-y-3">
        <h2 className="font-semibold">{top ? top.name : t.browse}</h2>
        {top ? (
          <>
            <Button variant="ghost" size="sm" onClick={() => setOpen(null)}>
              {t.allCategories}
            </Button>
            <ul className="grid gap-2 sm:grid-cols-2">
              {top.children.map((child) => (
                <li key={child.slug}>
                  <button
                    type="button"
                    onClick={() => void choose({ slug: child.slug, path: [top.name, child.name], presets: [] })}
                    className="flex min-h-12 w-full items-center justify-between rounded-xl border border-line px-3 py-2 text-left hover:bg-surface"
                  >
                    {child.name}
                    <Icon name="chevronRight" className="size-5 text-muted" />
                  </button>
                </li>
              ))}
            </ul>
          </>
        ) : (
          <ul className="grid gap-2 sm:grid-cols-2">
            {tree.map((category) => (
              <li key={category.slug}>
                <button
                  type="button"
                  onClick={() =>
                    category.children.length > 0
                      ? setOpen(category.slug)
                      : void choose({ slug: category.slug, path: [category.name], presets: [] })
                  }
                  className="flex min-h-12 w-full items-center justify-between rounded-xl border border-line px-3 py-2 text-left font-medium hover:bg-surface"
                >
                  {category.name}
                  <Icon name="chevronRight" className="size-5 text-muted" />
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
