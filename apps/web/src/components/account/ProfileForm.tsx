"use client";

import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { SelectField, TextField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import { LOCALE_NAMES, LOCALES, type Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import type { Member } from "@/lib/api/me";
import type { District } from "@/lib/api/places";

type Text = Dictionary["account"]["profile"] & { network: string; unknown: string };

/**
 * The member's profile (K-1-13, ACC-04): name, the language Marketeka writes to them in, and their
 * district. Only the fields that changed are sent; the API's messages say what is wrong.
 */
export function ProfileForm({ locale, user, districts, t }: { locale: Locale; user: Member; districts: District[]; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [saved, setSaved] = useState({ name: user.display_name ?? "", language: user.locale, district: user.district?.slug ?? "" });
  const [name, setName] = useState(saved.name);
  const [language, setLanguage] = useState<Locale>(saved.language);
  const [district, setDistrict] = useState(saved.district);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  const changes = {
    ...(name.trim() !== saved.name ? { display_name: name.trim() === "" ? null : name } : {}),
    ...(language !== saved.language ? { locale: language } : {}),
    ...(district !== saved.district ? { district: district === "" ? null : district } : {}),
  };
  const changed = Object.keys(changes).length > 0;

  async function save() {
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.PATCH("/me", { body: changes });
      if (data) {
        const next = { name: data.data.display_name ?? "", language: data.data.locale, district: data.data.district?.slug ?? "" };
        setSaved(next);
        setName(next.name);
        toast(t.saved, "success");
      } else {
        setFailure(describeFailure(error, t.unknown, ["display_name", "district", "locale"]));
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
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (changed) void save();
      }}
    >
      {failure && !failure.field ? (
        <Banner tone="danger" role="alert">
          {failure.message}
        </Banner>
      ) : null}
      <TextField
        id="profile-name"
        name="display_name"
        label={t.nameLabel}
        hint={t.nameHint}
        error={fieldError("display_name")}
        autoComplete="name"
        maxLength={60}
        value={name}
        onChange={(event) => setName(event.target.value)}
      />
      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField
          id="profile-language"
          name="locale"
          label={t.languageLabel}
          hint={t.languageHint}
          error={fieldError("locale")}
          value={language}
          onChange={(event) => setLanguage(event.target.value as Locale)}
        >
          {LOCALES.map((code) => (
            <option key={code} value={code} lang={code}>
              {LOCALE_NAMES[code].name}
            </option>
          ))}
        </SelectField>
        <SelectField
          id="profile-district"
          name="district"
          label={t.districtLabel}
          hint={t.districtHint}
          error={fieldError("district")}
          value={district}
          onChange={(event) => setDistrict(event.target.value)}
        >
          <option value="">{t.districtNone}</option>
          {districts.map((place) => (
            <option key={place.slug} value={place.slug}>
              {place.name}
            </option>
          ))}
        </SelectField>
      </div>
      <Button type="submit" busy={busy} disabled={!changed}>
        {busy ? t.saving : t.save}
      </Button>
    </form>
  );
}
