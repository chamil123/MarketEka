"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { CheckboxField, TextAreaField, TextField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPrice } from "@/i18n/format";
import { parsePrice } from "@/i18n/price";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { CategoryForm, Draft } from "@/lib/api/posting";
import type { operations } from "@/lib/api/schema";
import { change, sections, suggestTitle, valuesOf, type FormValues } from "@/lib/posting/form";
import { fillSuggestions, stillSuggested, SUGGESTIONS_POLL_MS, SUGGESTIONS_POLLS } from "@/lib/posting/suggestions";
import { FieldInput } from "./FieldInput";
import { useAutosave } from "@/lib/posting/autosave";
import { AutosaveNote } from "./AutosaveNote";
import { FormatToolbar } from "./FormatToolbar";

type Check = operations["v1.catalogue.categories.form.check"]["responses"][200]["content"]["application/json"]["data"];
type Text = Dictionary["post"]["details"] & { network: string; unknown: string; autosave: Dictionary["post"]["autosave"] };

/** What was typed on this step and not yet saved by it (K-2-09), as the API keeps it. */
type Typed = { values?: FormValues; title?: string | null; description?: string | null; price?: string | null; price_confirmed?: boolean; negotiable?: boolean };

const CHECK_DELAY_MS = 300;
const TITLE = { min: 8, max: 80 };

/**
 * Step 3 of posting (K-2-06, 09 §5.5): the category's fields, drawn from its definition and
 * checked by the API while the seller types (errors show once a field is left), a title
 * suggested from the fields, and a price read as typed ("48.5 lakhs" is Rs. 4,850,000).
 *
 * With `suggest` (D29: the feature is on and the draft is a new ad), the details the photos
 * suggest fill the fields the seller has left empty and untouched, marked, for the seller to check.
 * Only on a first visit to the step: once typing is saved, the saved values come back instead.
 */
export function DetailsForm({ locale, draft, form, t, suggest = false }: { locale: Locale; draft: Draft; form: CategoryForm; t: Text; suggest?: boolean }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const fields = form.fields;
  const slug = draft.category.slug;

  // Typing saved on another device, or before the tab closed, comes first (K-2-09).
  const typed = draft.progress?.step === "details" ? (draft.progress.data as Typed) : null;
  const [values, setValues] = useState<FormValues>(() => typed?.values ?? valuesOf(draft.values));
  const [touched, setTouched] = useState<Set<string>>(new Set());
  const [check, setCheck] = useState<Check | null>(null);
  const [title, setTitle] = useState(typed?.title || draft.details?.title || "");
  const [titleEdited, setTitleEdited] = useState(Boolean(typed?.title || draft.details?.title));
  const [description, setDescription] = useState(typed?.description ?? draft.details?.description ?? "");
  const descriptionBox = useRef<HTMLTextAreaElement>(null);
  const [price, setPrice] = useState(typed?.price ?? (draft.details?.price ? String(draft.details.price.amount_minor / 100) : ""));
  const [negotiable, setNegotiable] = useState(typed?.negotiable ?? draft.details?.negotiable ?? false);
  const [confirmed, setConfirmed] = useState(typed?.price_confirmed ?? draft.details?.price_confirmed ?? false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [general, setGeneral] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // Suggestions from the photos (D29): what was filled, and whether the photos are still being read.
  const [fromPhotos, setFromPhotos] = useState<Set<string>>(new Set());
  const [filledCount, setFilledCount] = useState(0);
  const [reading, setReading] = useState(false);
  const latest = useRef(values);
  const handled = useRef(new Set<string>());
  const askSuggestions = suggest && !typed && !draft.details;

  useEffect(() => {
    latest.current = values;
  }, [values]);

  useEffect(() => {
    if (!askSuggestions) return;
    let stopped = false;
    let polls = 0;
    let timer: number | undefined;

    async function ask() {
      try {
        const { data } = await api.GET("/posting/drafts/{id}/suggestions", { params: { path: { id: draft.id } } });
        if (stopped) return;
        const answer = data?.data;
        if (answer?.status === "pending" && polls < SUGGESTIONS_POLLS) {
          polls += 1;
          setReading(true);
          timer = window.setTimeout(ask, SUGGESTIONS_POLL_MS);
          return;
        }
        setReading(false);
        if (answer?.status !== "ready") return;
        const result = fillSuggestions(fields, latest.current, handled.current, answer.fields);
        if (result.filled.length === 0) return;
        setValues(result.values);
        setFromPhotos(new Set(result.filled));
        setFilledCount(result.filled.length);
      } catch {
        // No suggestions: the seller fills the form as without them.
        if (!stopped) setReading(false);
      }
    }
    void ask();

    return () => {
      stopped = true;
      window.clearTimeout(timer);
    };
  }, [api, askSuggestions, draft.id, fields]);

  useEffect(() => {
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
      try {
        const { data } = await api.POST("/categories/{slug}/form/check", {
          params: { path: { slug } },
          body: { ad_type: draft.ad_type, values },
          signal: controller.signal,
        });
        if (data) setCheck(data.data);
      } catch {
        // A newer change replaced this check, or the network failed: keep the last answer.
      }
    }, CHECK_DELAY_MS);

    return () => {
      controller.abort();
      window.clearTimeout(timer);
    };
  }, [api, slug, draft.ad_type, values]);

  const suggested = suggestTitle(fields, values);
  const shownTitle = titleEdited ? title : suggested || title;
  const rupees = price.trim() === "" ? null : parsePrice(price);
  const wanted = draft.ad_type === "wanted";
  const fieldError = (key: string): string | undefined => errors[`details.values.${key}`] ?? (touched.has(key) ? (check?.errors as Record<string, string> | undefined)?.[key] : undefined);

  const autosave = useAutosave(locale, draft.id, "details", { values, title: titleEdited ? title : "", description, price, price_confirmed: confirmed, negotiable });

  async function save() {
    autosave.stop();
    setBusy(true);
    setGeneral(null);
    setErrors({});
    try {
      const { data, error } = await api.PATCH("/posting/drafts/{id}", {
        params: { path: { id: draft.id } },
        body: { details: { values, title: shownTitle, description, price, price_confirmed: confirmed, negotiable } },
      });
      if (data) {
        router.push(localePath(locale, `/post/${draft.id}/place`));
        return;
      }
      autosave.resume();
      if (isApiError(error) && error.error.fields) {
        setErrors(Object.fromEntries(Object.entries(error.error.fields).map(([key, messages]) => [key, messages[0] ?? ""])));
        setGeneral(t.fix);
        setTouched(new Set(fields.map((field) => field.key)));
      } else {
        setGeneral(isApiError(error) ? error.error.message : t.unknown);
      }
    } catch {
      setGeneral(t.network);
      autosave.resume();
    }
    setBusy(false);
  }

  return (
    <form
      noValidate
      className="space-y-8"
      onSubmit={(event) => {
        event.preventDefault();
        void save();
      }}
    >
      {general ? (
        <Banner tone="danger" role="alert">
          {general}
        </Banner>
      ) : null}

      {askSuggestions ? (
        // In the page always, so a screen reader hears "Reading your photos…" when it comes.
        <p role="status" aria-live="polite" className={reading ? "text-sm text-muted" : "sr-only"}>
          {reading ? t.suggestions.reading : ""}
        </p>
      ) : null}
      {filledCount > 0 ? <Banner tone="info">{filledCount === 1 ? t.suggestions.filledOne : fill(t.suggestions.filled, { count: filledCount })}</Banner> : null}

      {sections(fields, check?.visible ?? null).map((section) => (
        <fieldset key={section.group} className="space-y-4">
          <legend className="mb-1 text-lg font-semibold">{t.groups[section.group as keyof typeof t.groups] ?? section.group}</legend>
          {section.group === "private" ? <p className="text-sm text-muted">{t.privateHint}</p> : null}
          {section.fields.map((field) => (
            <FieldInput
              key={field.key}
              field={field}
              fields={fields}
              values={values}
              required={check?.required.includes(field.key) ?? false}
              error={fieldError(field.key)}
              suggested={fromPhotos.has(field.key)}
              t={t}
              onChange={(value) => {
                handled.current.add(field.key);
                const next = change(fields, values, field.key, value);
                setValues(next);
                setFromPhotos((current) => stillSuggested(current, field.key, next));
              }}
              onBlur={() => {
                handled.current.add(field.key);
                setTouched((current) => new Set(current).add(field.key));
              }}
            />
          ))}
        </fieldset>
      ))}

      <fieldset className="space-y-4">
        <TextField
          id="ad-title"
          label={t.adTitle}
          hint={fill(t.adTitleHint, TITLE)}
          error={errors["details.title"]}
          maxLength={TITLE.max + 20}
          value={shownTitle}
          onChange={(event) => {
            setTitle(event.target.value);
            setTitleEdited(true);
          }}
        />
        <TextAreaField
          id="ad-description"
          label={t.description}
          hint={t.descriptionHint}
          error={errors["details.description"]}
          rows={6}
          ref={descriptionBox}
          toolbar={<FormatToolbar target={descriptionBox} value={description} onChange={setDescription} t={t.format} />}
          value={description}
          onChange={(event) => setDescription(event.target.value)}
        />
      </fieldset>

      <fieldset className="space-y-3">
        <TextField
          id="ad-price"
          label={wanted || !form.category.price_required ? t.priceOptional : t.price}
          hint={rupees !== null ? fill(t.pricePreview, { price: formatPrice(rupees * 100, locale) }) : price.trim() !== "" ? t.priceUnreadable : t.priceHint}
          error={errors["details.price"]}
          inputMode="text"
          autoComplete="off"
          value={price}
          onChange={(event) => {
            setPrice(event.target.value);
            setConfirmed(false);
          }}
        />
        {errors["details.price_confirmed"] ? (
          <Banner tone="caution" role="alert">
            <p>{errors["details.price_confirmed"]}</p>
            <CheckboxField id="ad-price-confirm" label={t.confirmPrice} checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
          </Banner>
        ) : null}
        <CheckboxField id="ad-negotiable" label={t.negotiable} checked={negotiable} onChange={(event) => setNegotiable(event.target.checked)} />
      </fieldset>

      <div className="space-y-2">
        <AutosaveNote status={autosave.status} t={t.autosave} />
        <Button type="submit" size="lg" block busy={busy}>
          {busy ? t.saving : t.save}
        </Button>
      </div>
    </form>
  );
}
