"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { CheckboxField, SelectField, TextAreaField, TextField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatClockTime } from "@/i18n/format";
import { textLength } from "@/i18n/text";
import { browserApi } from "@/lib/api/browser";
import type { BusinessAccount } from "@/lib/api/business";
import { describeFailure, isApiError } from "@/lib/api/errors";
import type { District } from "@/lib/api/places";
import { DAYS, type Day } from "@/lib/shop/hours";

export type ShopSettings = NonNullable<BusinessAccount["shop"]>;
export type ShopFormText = Dictionary["account"]["business"]["shop"] & { days: Dictionary["shop"]["days"]; network: string; unknown: string };

type DayHours = { open: boolean; opens: string; closes: string };
type Branch = { key: number; name: string; district: string; city: string; cityName: string; address: string };
type Place = { slug: string; name: string };

/** Every half hour of the day, and midnight as a closing time: a native picker, quick on a phone. */
const TIMES = Array.from({ length: 49 }, (_, index) => `${String(Math.floor(index / 2)).padStart(2, "0")}:${index % 2 ? "30" : "00"}`);

function startingHours(shop: ShopSettings): Record<Day, DayHours> {
  return Object.fromEntries(
    DAYS.map((day) => {
      const hours = shop.hours?.[day] ?? null;
      return [day, { open: hours !== null, opens: hours?.opens ?? "09:00", closes: hours?.closes ?? "17:00" }];
    }),
  ) as Record<Day, DayHours>;
}

/**
 * The shop page's details (K-5-03), saved all at once: what the shop says about itself, its hours,
 * its branches and which verified number takes WhatsApp chats. The API checks everything (no
 * phone numbers or addresses in the text) and names each field it refuses.
 */
export function ShopForm({ locale, shop, districts, t }: { locale: Locale; shop: ShopSettings; districts: District[]; t: ShopFormText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [about, setAbout] = useState(shop.about ?? "");
  const [hours, setHours] = useState(() => startingHours(shop));
  const [branches, setBranches] = useState<Branch[]>(() =>
    shop.branches.map((branch, key) => ({ key, name: branch.name, district: branch.district?.slug ?? "", city: branch.city.slug, cityName: branch.city.name, address: branch.address })),
  );
  const [nextKey, setNextKey] = useState(shop.branches.length);
  const [whatsapp, setWhatsapp] = useState(shop.whatsapp_phone_id === null ? "" : String(shop.whatsapp_phone_id));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [general, setGeneral] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  function setDay(day: Day, change: Partial<DayHours>) {
    setHours((current) => ({ ...current, [day]: { ...current[day], ...change } }));
  }

  function setBranch(key: number, change: Partial<Branch>) {
    setBranches((current) => current.map((branch) => (branch.key === key ? { ...branch, ...change } : branch)));
  }

  async function save() {
    setBusy(true);
    setErrors({});
    setGeneral(null);
    try {
      const { error, response } = await api.PUT("/me/business/shop", {
        body: {
          about: about.trim() === "" ? null : about,
          // A closed day is left out; no day open means no hours on the page.
          hours: Object.fromEntries(DAYS.filter((day) => hours[day].open).map((day) => [day, { opens: hours[day].opens, closes: hours[day].closes }])),
          branches: branches.map(({ name, district, city, address }) => ({ name, district, city, address })),
          whatsapp_phone_id: whatsapp === "" ? null : Number(whatsapp),
        },
      });
      if (response.ok) {
        toast(t.saved, "success");
        router.refresh();
      } else if (isApiError(error) && error.error.fields) {
        setErrors(Object.fromEntries(Object.entries(error.error.fields).map(([key, messages]) => [key, messages[0] ?? ""])));
        setGeneral(error.error.message);
      } else {
        setGeneral(describeFailure(error, t.unknown).message);
      }
    } catch {
      setGeneral(t.network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-6">
      <ShopLogo locale={locale} shop={shop} t={t} />

      <form
        noValidate
        className="space-y-6"
        onSubmit={(event) => {
          event.preventDefault();
          if (!busy) void save();
        }}
      >
        {general ? (
          <Banner tone="danger" role="alert">
            {general}
          </Banner>
        ) : null}

        <TextAreaField
          id="shop-about"
          label={t.about}
          hint={fill(t.aboutHint, { max: shop.about_max })}
          error={errors.about}
          value={about}
          onChange={(event) => setAbout(event.target.value)}
          rows={5}
        />
        <p className="-mt-4 text-end text-sm text-muted" aria-live="polite">
          {textLength(about)} / {shop.about_max}
        </p>

        <fieldset className="space-y-3">
          <legend className="font-semibold">{t.hours}</legend>
          <p className="text-sm text-muted">{t.hoursHint}</p>
          {DAYS.map((day) => (
            <div key={day} className="space-y-2 rounded-xl border border-line p-3">
              <CheckboxField id={`shop-open-${day}`} label={fill(t.openOn, { day: t.days[day] })} checked={hours[day].open} onChange={(event) => setDay(day, { open: event.target.checked })} />
              {hours[day].open ? (
                <div className="grid grid-cols-2 gap-3">
                  <SelectField id={`shop-opens-${day}`} label={t.opens} value={hours[day].opens} onChange={(event) => setDay(day, { opens: event.target.value })}>
                    {TIMES.slice(0, -1).map((time) => (
                      <option key={time} value={time}>
                        {formatClockTime(time, locale)}
                      </option>
                    ))}
                    {TIMES.includes(hours[day].opens) ? null : <option value={hours[day].opens}>{formatClockTime(hours[day].opens, locale)}</option>}
                  </SelectField>
                  <SelectField id={`shop-closes-${day}`} label={t.closes} value={hours[day].closes} onChange={(event) => setDay(day, { closes: event.target.value })}>
                    {TIMES.slice(1).map((time) => (
                      <option key={time} value={time}>
                        {formatClockTime(time, locale)}
                      </option>
                    ))}
                    {TIMES.includes(hours[day].closes) ? null : <option value={hours[day].closes}>{formatClockTime(hours[day].closes, locale)}</option>}
                  </SelectField>
                </div>
              ) : null}
              {errors[`hours.${day}`] ? (
                <p role="alert" className="text-sm font-medium text-danger">
                  {errors[`hours.${day}`]}
                </p>
              ) : null}
            </div>
          ))}
        </fieldset>

        <fieldset className="space-y-3">
          <legend className="font-semibold">{t.branches}</legend>
          <p className="text-sm text-muted">{fill(t.branchesHint, { max: shop.max_branches })}</p>
          {errors.branches ? (
            <p role="alert" className="text-sm font-medium text-danger">
              {errors.branches}
            </p>
          ) : null}
          {branches.map((branch, index) => (
            <BranchFields
              key={branch.key}
              index={index}
              branch={branch}
              districts={districts}
              locale={locale}
              errors={errors}
              t={t}
              onChange={(change) => setBranch(branch.key, change)}
              onRemove={() => setBranches((current) => current.filter((other) => other.key !== branch.key))}
            />
          ))}
          {branches.length < shop.max_branches ? (
            <Button
              variant="secondary"
              onClick={() => {
                setBranches((current) => [...current, { key: nextKey, name: "", district: "", city: "", cityName: "", address: "" }]);
                setNextKey((key) => key + 1);
              }}
            >
              {t.addBranch}
            </Button>
          ) : null}
        </fieldset>

        <SelectField id="shop-whatsapp" label={t.whatsapp} hint={t.whatsappHint} error={errors.whatsapp_phone_id} value={whatsapp} onChange={(event) => setWhatsapp(event.target.value)}>
          <option value="">{t.whatsappNone}</option>
          {shop.phones.map((phone) => (
            <option key={phone.id} value={String(phone.id)}>
              {phone.number}
            </option>
          ))}
        </SelectField>

        <Button type="submit" size="lg" block busy={busy}>
          {busy ? t.saving : t.save}
        </Button>
      </form>
    </div>
  );
}

/** One branch: its name, district and town (the town list follows the district, as in posting), and address. */
function BranchFields({
  index,
  branch,
  districts,
  locale,
  errors,
  t,
  onChange,
  onRemove,
}: {
  index: number;
  branch: Branch;
  districts: District[];
  locale: Locale;
  errors: Record<string, string>;
  t: ShopFormText;
  onChange: (change: Partial<Branch>) => void;
  onRemove: () => void;
}) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [cities, setCities] = useState<{ district: string; places: Place[] }>({ district: "", places: [] });

  useEffect(() => {
    if (branch.district === "") return;
    const controller = new AbortController();
    api
      .GET("/locations", { params: { query: { parent: branch.district } }, signal: controller.signal })
      .then(({ data }) => setCities({ district: branch.district, places: data ? data.data.map((place) => ({ slug: place.slug, name: place.name })) : [] }))
      .catch(() => undefined);

    return () => controller.abort();
  }, [api, branch.district]);

  // Until the towns arrive, the saved town stays listed, so the choice is not lost.
  const loaded = cities.district === branch.district ? cities.places : [];
  const places = branch.city !== "" && !loaded.some((place) => place.slug === branch.city) ? [{ slug: branch.city, name: branch.cityName }, ...loaded] : loaded;
  const number = index + 1;
  const prefix = `shop-branch-${branch.key}`;

  return (
    <div className="space-y-3 rounded-xl border border-line p-3">
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="font-semibold">{fill(t.branch, { number })}</h3>
        <Button variant="ghost" size="sm" className="ms-auto" onClick={onRemove}>
          {fill(t.removeBranch, { number })}
        </Button>
      </div>
      <TextField id={`${prefix}-name`} label={t.branchName} error={errors[`branches.${index}.name`]} value={branch.name} maxLength={80} onChange={(event) => onChange({ name: event.target.value })} />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <SelectField id={`${prefix}-district`} label={t.district} value={branch.district} onChange={(event) => onChange({ district: event.target.value, city: "", cityName: "" })}>
          <option value="">{t.chooseDistrict}</option>
          {districts.map((district) => (
            <option key={district.slug} value={district.slug}>
              {district.name}
            </option>
          ))}
        </SelectField>
        <SelectField
          id={`${prefix}-city`}
          label={t.city}
          error={errors[`branches.${index}.city`]}
          value={branch.city}
          disabled={branch.district === ""}
          onChange={(event) => onChange({ city: event.target.value, cityName: event.target.selectedOptions[0]?.text ?? "" })}
        >
          <option value="">{branch.district === "" ? t.districtFirst : t.chooseCity}</option>
          {places.map((place) => (
            <option key={place.slug} value={place.slug}>
              {place.name}
            </option>
          ))}
        </SelectField>
      </div>
      <TextField id={`${prefix}-address`} label={t.address} error={errors[`branches.${index}.address`]} value={branch.address} maxLength={200} onChange={(event) => onChange({ address: event.target.value })} />
    </div>
  );
}

/** The logo: sent on its own (multipart), cleaned by a worker on the API, then shown here and on the page. */
function ShopLogo({ locale, shop, t }: { locale: Locale; shop: ShopSettings; t: ShopFormText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [failure, setFailure] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function send(form: HTMLFormElement) {
    const body = new FormData(form);
    const file = body.get("logo");
    if (!(file instanceof File) || file.size === 0) return;
    setBusy(true);
    setFailure(null);
    try {
      // FormData goes as multipart: the browser sets the boundary.
      const { error, response } = await api.POST("/me/business/logo", { body: body as never });
      if (response.ok) {
        toast(t.logoSent, "success");
        form.reset();
        router.refresh();
      } else {
        setFailure(describeFailure(error, t.unknown, ["logo"]).message);
      }
    } catch {
      setFailure(t.network);
    }
    setBusy(false);
  }

  async function remove() {
    setBusy(true);
    setFailure(null);
    try {
      const { error, response } = await api.DELETE("/me/business/logo");
      if (response.ok) {
        toast(t.logoRemoved, "success");
        router.refresh();
      } else {
        setFailure(describeFailure(error, t.unknown).message);
      }
    } catch {
      setFailure(t.network);
    }
    setBusy(false);
  }

  return (
    <form
      noValidate
      encType="multipart/form-data"
      className="space-y-3"
      onSubmit={(event) => {
        event.preventDefault();
        if (!busy) void send(event.currentTarget);
      }}
    >
      <div className="flex flex-wrap items-center gap-4">
        {shop.logo ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={shop.logo.thumb} width={64} height={64} alt={t.logoAlt} className="size-16 rounded-2xl border border-line bg-bg object-contain" />
        ) : (
          <p className="text-sm text-muted">{t.logoNone}</p>
        )}
        {shop.logo ? (
          <Button variant="ghost" size="sm" busy={busy} onClick={() => void remove()}>
            {t.logoRemove}
          </Button>
        ) : null}
      </div>
      <TextField id="shop-logo" name="logo" type="file" label={t.logo} hint={fill(t.logoHint, { mb: shop.logo_max_mb })} error={failure ?? undefined} accept="image/jpeg,image/png,image/webp" />
      <Button type="submit" variant="secondary" busy={busy}>
        {t.logoSend}
      </Button>
    </form>
  );
}
