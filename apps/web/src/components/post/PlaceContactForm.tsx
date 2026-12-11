"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { CheckboxField, SelectField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { District } from "@/lib/api/places";
import type { Draft, Phone } from "@/lib/api/posting";
import { AddPhone } from "./AddPhone";
import { useAutosave } from "@/lib/posting/autosave";
import type { ReverifyText } from "@/components/account/Reverify";
import { AutosaveNote } from "./AutosaveNote";

type Text = Dictionary["post"]["place"] & {
  title: string;
  save: string;
  saving: string;
  fix: string;
  neverShare: string;
  phoneInvalid: string;
  phoneVerified: string;
  network: string;
  unknown: string;
  autosave: Dictionary["post"]["autosave"];
  verify: ReverifyText;
};

/** What was typed on this step and not yet saved by it (K-2-09), as the API keeps it. */
type Typed = { district?: string | null; city?: string | null; phones?: string[]; whatsapp?: boolean };

/**
 * Step 4 of posting (K-2-07, 09 §5.5): the district and town, and how buyers reach the seller.
 * Chat is always on (FR-M1); phone numbers are the seller's own verified ones only (BR5), and a
 * new one is added by a code to it; WhatsApp goes to the numbers chosen.
 */
export function PlaceContactForm({ locale, draft, districts, phones: initialPhones, t }: { locale: Locale; draft: Draft; districts: District[]; phones: Phone[]; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();

  // Choices made on another device, or before the tab closed, come first (K-2-09).
  const typed = draft.progress?.step === "place" ? (draft.progress.data as Typed) : null;
  const [district, setDistrict] = useState(typed?.district || draft.place?.district.slug || "");
  const [cities, setCities] = useState<District[]>([]);
  const [city, setCity] = useState(typed?.city || draft.place?.city.slug || "");
  const [phones, setPhones] = useState(initialPhones);
  const [chosen, setChosen] = useState<string[]>(typed?.phones ?? draft.contact?.phones ?? initialPhones.filter((p) => p.primary).map((p) => p.number));
  const [whatsapp, setWhatsapp] = useState(typed?.whatsapp ?? draft.contact?.whatsapp ?? false);
  const [adding, setAdding] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [general, setGeneral] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (district === "") {
      setCities([]);
      return;
    }
    const controller = new AbortController();
    api
      .GET("/locations", { params: { query: { parent: district } }, signal: controller.signal })
      .then(({ data }) => setCities(data ? data.data.map((place) => ({ slug: place.slug, name: place.name })) : []))
      .catch(() => undefined);

    return () => controller.abort();
  }, [api, district]);

  const autosave = useAutosave(locale, draft.id, "place", { district, city, phones: chosen, whatsapp });

  async function save() {
    autosave.stop();
    setBusy(true);
    setGeneral(null);
    setErrors({});
    try {
      const { data, error } = await api.PATCH("/posting/drafts/{id}", {
        params: { path: { id: draft.id } },
        body: { place: { district, city }, contact: { phones: chosen, whatsapp: whatsapp && chosen.length > 0 } },
      });
      if (data) {
        router.push(localePath(locale, `/post/${draft.id}/check`));
        router.refresh();
        return;
      }
      autosave.resume();
      if (isApiError(error) && error.error.fields) {
        setErrors(Object.fromEntries(Object.entries(error.error.fields).map(([key, messages]) => [key, messages[0] ?? ""])));
        setGeneral(t.fix);
      } else {
        setGeneral(isApiError(error) ? error.error.message : t.unknown);
      }
    } catch {
      setGeneral(t.network);
      autosave.resume();
    }
    setBusy(false);
  }

  const phoneError = Object.entries(errors).find(([key]) => key.startsWith("contact.phones"))?.[1];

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

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <SelectField
          id="place-district"
          label={t.district}
          error={errors["place.district"]}
          value={district}
          onChange={(event) => {
            setDistrict(event.target.value);
            setCity("");
          }}
        >
          <option value="">{t.chooseDistrict}</option>
          {districts.map((place) => (
            <option key={place.slug} value={place.slug}>
              {place.name}
            </option>
          ))}
        </SelectField>
        <SelectField id="place-city" label={t.city} error={errors["place.city"]} value={city} disabled={district === ""} onChange={(event) => setCity(event.target.value)}>
          <option value="">{district === "" ? t.districtFirst : t.chooseCity}</option>
          {cities.map((place) => (
            <option key={place.slug} value={place.slug}>
              {place.name}
            </option>
          ))}
        </SelectField>
      </fieldset>

      <fieldset className="space-y-3">
        <legend className="mb-1 text-lg font-semibold">{t.contact}</legend>
        <CheckboxField id="contact-chat" label={t.chat} hint={t.chatHint} checked disabled readOnly />
        <p className="text-sm text-muted">{t.phonesHint}</p>
        {phones.map((phone) => (
          <div key={phone.number} className="flex flex-wrap items-center gap-2">
            <CheckboxField
              id={`contact-${phone.number.replace(/\s/g, "")}`}
              label={phone.number}
              checked={chosen.includes(phone.number)}
              onChange={(event) => setChosen(event.target.checked ? [...chosen, phone.number] : chosen.filter((n) => n !== phone.number))}
            />
            <Badge tone="verified">{t.phoneVerified}</Badge>
          </div>
        ))}
        {phoneError ? <p className="text-sm font-medium text-danger">{phoneError}</p> : null}
        <CheckboxField
          id="contact-whatsapp"
          label={t.whatsapp}
          error={errors["contact.whatsapp"]}
          checked={whatsapp && chosen.length > 0}
          disabled={chosen.length === 0}
          onChange={(event) => setWhatsapp(event.target.checked)}
        />
        {adding ? (
          <AddPhone
            locale={locale}
            t={t}
            onCancel={() => setAdding(false)}
            onAdded={(list, added) => {
              setPhones(list);
              setChosen((current) => [...new Set([...current, added])]);
              setAdding(false);
              toast(t.added, "success");
            }}
          />
        ) : (
          <Button variant="ghost" onClick={() => setAdding(true)}>
            {t.addNumber}
          </Button>
        )}
      </fieldset>

      <div className="space-y-2">
        <AutosaveNote status={autosave.status} t={t.autosave} />
        <Button type="submit" size="lg" block busy={busy} disabled={district === "" || city === ""}>
          {busy ? t.saving : t.save}
        </Button>
      </div>
    </form>
  );
}
