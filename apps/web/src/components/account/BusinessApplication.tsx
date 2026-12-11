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
import type { BusinessAccount } from "@/lib/api/business";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";

export type BusinessApplicationText = Dictionary["account"]["business"]["form"] & { network: string; unknown: string };

const FIELDS = ["name", "type", "registration_no", "document", "photos"] as const;

/**
 * Applying as a business (K-5-01): the name and number as the registration paper shows them, the
 * kind of paper, and its photos, sent together (multipart). The API checks everything and says
 * what is wrong; the photos never stay on the device's screen after sending.
 */
export function BusinessApplication({ locale, account, again, t }: { locale: Locale; account: BusinessAccount; again: boolean; t: BusinessApplicationText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  async function send(form: HTMLFormElement) {
    const body = new FormData(form);
    const photos = body.getAll("photos[]").filter((file) => file instanceof File && file.size > 0);
    if (photos.length > account.max_photos) {
      setFailure({ code: "photos", field: "photos", message: fill(t.tooMany, { max: account.max_photos }) });
      return;
    }
    setBusy(true);
    setFailure(null);
    try {
      // FormData goes as multipart: the browser sets the boundary.
      const { data, error } = await api.POST("/me/business", { body: body as never });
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
  const business = account.business;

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
      <TextField id="business-name" name="name" label={t.name} hint={t.nameHint} error={fieldError("name")} defaultValue={business?.name ?? ""} maxLength={120} required autoComplete="organization" />
      <SelectField id="business-type" name="type" label={t.type} error={fieldError("type")} defaultValue={business?.type ?? ""} required>
        <option value="" disabled>
          {t.choose}
        </option>
        {account.types.map((type) => (
          <option key={type.value} value={type.value}>
            {type.label}
          </option>
        ))}
      </SelectField>
      <TextField
        id="business-registration"
        name="registration_no"
        label={t.registration}
        hint={t.registrationHint}
        error={fieldError("registration_no")}
        defaultValue={business?.registration_no ?? ""}
        maxLength={40}
        required
        autoCapitalize="characters"
        spellCheck={false}
      />
      <SelectField id="business-document" name="document" label={t.document} error={fieldError("document")} defaultValue="" required>
        <option value="" disabled>
          {t.choose}
        </option>
        {account.documents.map((document) => (
          <option key={document.value} value={document.value}>
            {document.label}
          </option>
        ))}
      </SelectField>
      <TextField
        id="business-photos"
        name="photos[]"
        type="file"
        label={t.photos}
        hint={fill(t.photosHint, { max: account.max_photos, mb: account.max_mb })}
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
