"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { SelectField, TextField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import type { IdentityCheck } from "@/lib/api/identity";

export type IdentityCheckFormText = Dictionary["account"]["identity"]["form"] & { network: string; unknown: string };

const FIELDS = ["name", "document", "number", "photos"] as const;

/**
 * Sending an identity paper to be checked (K-5-10): the name and number as the paper shows them,
 * the kind of paper, and its photos, sent together (multipart). The API checks everything and
 * says what is wrong. Nothing typed here is kept on the device: the form is emptied once sent.
 */
export function IdentityCheckForm({ locale, check, again, t }: { locale: Locale; check: IdentityCheck; again: boolean; t: IdentityCheckFormText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  async function send(form: HTMLFormElement) {
    const body = new FormData(form);
    const photos = body.getAll("photos[]").filter((file) => file instanceof File && file.size > 0);
    if (photos.length > check.max_photos) {
      setFailure({ code: "photos", field: "photos", message: fill(t.tooMany, { max: check.max_photos }) });
      return;
    }
    setBusy(true);
    setFailure(null);
    try {
      // FormData goes as multipart: the browser sets the boundary.
      const { data, error } = await api.POST("/me/identity-check", { body: body as never });
      if (data) {
        toast(t.sent, "success");
        form.reset();
        router.refresh();
      } else {
        const fields = [...FIELDS, ...photos.map((_, index) => `photos.${index}`)];
        const described = describeFailure(error, t.unknown, fields);
        setFailure(described.field?.startsWith("photos.") ? { ...described, field: "photos" } : described);
      }
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  const fieldError = (field: string) => (failure?.field === field ? failure.message : undefined);

  return (
    <form
      noValidate
      encType="multipart/form-data"
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (!busy) void send(event.currentTarget);
      }}
    >
      <h2 className="text-lg font-semibold">{again ? t.again : t.title}</h2>
      {failure && !failure.field ? (
        <Banner tone="danger" role="alert">
          {failure.message}
        </Banner>
      ) : null}
      <TextField id="identity-name" name="name" label={t.name} hint={t.nameHint} error={fieldError("name")} maxLength={120} required autoComplete="name" />
      <SelectField id="identity-document" name="document" label={t.document} error={fieldError("document")} defaultValue="" required>
        <option value="" disabled>
          {t.choose}
        </option>
        {check.documents.map((document) => (
          <option key={document.value} value={document.value}>
            {document.label}
          </option>
        ))}
      </SelectField>
      <TextField id="identity-number" name="number" label={t.number} hint={t.numberHint} error={fieldError("number")} maxLength={24} required autoComplete="off" autoCapitalize="characters" spellCheck={false} />
      <TextField
        id="identity-photos"
        name="photos[]"
        type="file"
        label={t.photos}
        hint={fill(t.photosHint, { max: check.max_photos, mb: check.max_mb })}
        error={fieldError("photos")}
        accept="image/jpeg,image/png,image/webp"
        multiple
        required
      />
      <Button type="submit" size="lg" block disabled={busy}>
        {busy ? t.sending : t.send}
      </Button>
    </form>
  );
}
