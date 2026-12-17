"use client";

import Link from "next/link";
import { useId, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { Chip } from "@/components/ui/Chip";
import { TextAreaField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import type { ReviewForm as Offer } from "@/lib/api/reviews";
import { pickTag } from "@/lib/reviews";

type Text = Dictionary["reviews"]["form"] & { network: string; unknown: string };

/**
 * Writing a review of a seller (K-5-09): the stars (required), up to `tags_max` of the offered
 * words, and the member's own words. The API decides whether it may be written and whether it shows
 * at once or after a check; this only sends it and says which.
 */
export function ReviewForm({ locale, ad, offer, back, t }: { locale: Locale; ad: string; offer: Offer; back: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const id = useId();
  const [rating, setRating] = useState(0);
  const [tags, setTags] = useState<string[]>([]);
  const [body, setBody] = useState("");
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [done, setDone] = useState<"published" | "held" | null>(null);

  async function send() {
    if (rating < 1) {
      setFailure({ code: "rating", message: t.chooseRating, field: "rating" });
      return;
    }
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/reviews", { body: { ad, rating, tags, body: body.trim() === "" ? null : body } });
      if (data) setDone(data.data.status === "held" ? "held" : "published");
      else setFailure(describeFailure(error, t.unknown, ["rating", "tags", "body"]));
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  if (done) {
    return (
      <Banner tone="success" role="status" action={<Link href={back} className="font-semibold underline">{t.back}</Link>}>
        {done === "held" ? t.held : t.sent}
      </Banner>
    );
  }

  const fieldError = (name: string) => (failure?.field === name ? failure.message : undefined);

  return (
    <form
      className="space-y-5"
      onSubmit={(event) => {
        event.preventDefault();
        void send();
      }}
    >
      {failure && !failure.field ? (
        <Banner tone="danger" role="alert">
          {failure.message}
        </Banner>
      ) : null}

      <fieldset className="space-y-1.5" aria-describedby={`${id}-rating-hint`}>
        <legend className="font-semibold">{t.rating}</legend>
        <p id={`${id}-rating-hint`} className="text-sm text-muted">
          {t.ratingHint}
        </p>
        <div className="flex gap-1">
          {[1, 2, 3, 4, 5].map((stars) => (
            <label key={stars} className="cursor-pointer">
              <input type="radio" name={`${id}-rating`} value={stars} checked={rating === stars} onChange={() => setRating(stars)} className="peer sr-only" />
              <span
                aria-hidden="true"
                className="flex size-11 items-center justify-center rounded-full text-3xl text-warning peer-focus-visible:outline-2 peer-focus-visible:outline-primary"
              >
                {stars <= rating ? "★" : "☆"}
              </span>
              <span className="sr-only">{fill(t.star, { rating: stars })}</span>
            </label>
          ))}
        </div>
        {fieldError("rating") ? (
          <p role="alert" className="text-sm font-medium text-danger">
            {fieldError("rating")}
          </p>
        ) : null}
      </fieldset>

      <fieldset className="space-y-2">
        <legend className="font-semibold">{fill(t.tags, { max: offer.tags_max })}</legend>
        <div className="flex flex-wrap gap-2">
          {offer.tags.map((tag) => (
            <Chip key={tag.key} selected={tags.includes(tag.key)} onClick={() => setTags((now) => pickTag(now, tag.key, offer.tags_max))}>
              {tag.label}
            </Chip>
          ))}
        </div>
        {fieldError("tags") ? (
          <p role="alert" className="text-sm font-medium text-danger">
            {fieldError("tags")}
          </p>
        ) : null}
      </fieldset>

      <TextAreaField
        id={`${id}-body`}
        label={t.body}
        hint={fill(t.bodyHint, { max: offer.body_max })}
        error={fieldError("body")}
        value={body}
        maxLength={offer.body_max}
        rows={4}
        onChange={(event) => setBody(event.target.value)}
      />

      <p className="text-sm text-muted">{t.rules}</p>
      <Button type="submit" busy={busy} size="lg" block>
        {t.send}
      </Button>
    </form>
  );
}
