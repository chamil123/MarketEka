import Link from "next/link";
import { Fragment } from "react";
import { SellerAds } from "@/components/seller/SellerAds";
import { RatingLine } from "@/components/reviews/RatingLine";
import { TrustFacts } from "@/components/trust/TrustFacts";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatClockTime } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { textLang } from "@/i18n/text";
import type { SellerProfile as Seller } from "@/lib/api/sellers";
import type { Shop } from "@/lib/api/shops";
import { DAYS } from "@/lib/shop/hours";
import { OpenNow } from "./OpenNow";
import { ShopWhatsApp } from "./ShopWhatsApp";

/**
 * A verified business's shop page (K-5-03, BIZ-03): its logo and name, the same trust facts as on
 * its ads, a WhatsApp button when the owner chose a number, what it says about itself (in the
 * language it was written), its hours, its branches, and its live ads a page at a time. Nothing
 * about the visitor: the page is the same for everyone. `seller` is null when the profile did not
 * answer; the shop is still shown.
 */
export function ShopProfile({ shop, seller, locale, t, now }: { shop: Shop; seller: Seller | null; locale: Locale; t: Dictionary; now: Date }) {
  const s = t.shop;
  const here = localePath(locale, `/shop/${shop.id}`);
  const place = [shop.type_label, shop.city?.name].filter(Boolean).join(" · ");

  return (
    <div className="space-y-5">
      <Card className="space-y-4">
        <div className="flex items-start gap-4">
          {shop.logo ? (
            // The API's own address, cleaned of metadata; at the top of the page, so never lazy.
            // eslint-disable-next-line @next/next/no-img-element
            <img
              src={shop.logo.thumb}
              srcSet={`${shop.logo.thumb} 128w, ${shop.logo.full} 512w`}
              sizes="80px"
              width={80}
              height={80}
              alt={fill(s.logoAlt, { name: shop.name })}
              className="size-20 shrink-0 rounded-2xl border border-line bg-bg object-contain"
            />
          ) : (
            <span aria-hidden="true" className="flex size-20 shrink-0 items-center justify-center rounded-2xl bg-primary-soft text-3xl font-bold text-primary">
              {Array.from(shop.name)[0] ?? ""}
            </span>
          )}
          <div className="min-w-0 space-y-1">
            <h1 className="text-2xl font-bold [overflow-wrap:anywhere]">{shop.name}</h1>
            {place ? <p className="text-sm text-muted">{place}</p> : null}
            {seller ? null : <Badge tone="verified">{t.ad.verifiedBusiness}</Badge>}
          </div>
        </div>
        {/* The team's sellers' reviews together (K-5-09), while reviews are on. */}
        <RatingLine rating={shop.rating} t={t.reviews} />
        {seller ? <TrustFacts facts={seller} locale={locale} t={t} /> : null}
        {shop.whatsapp ? (
          <div className="space-y-2">
            <ShopWhatsApp id={shop.id} locale={locale} t={{ whatsapp: s.whatsapp, whatsappOpening: s.whatsappOpening, network: t.errors.network, unknown: t.errors.unknown }} />
            <p className="text-sm text-muted">{s.whatsappNote}</p>
            <p className="text-sm text-muted">{t.ad.whatsappSafety}</p>
          </div>
        ) : null}
        <p>
          <Link href={localePath(locale, `/seller/${shop.id}/report`)} className="inline-flex min-h-11 items-center gap-2 text-sm text-muted underline">
            <Icon name="flag" className="size-4" />
            {s.report}
          </Link>
        </p>
      </Card>

      {shop.about ? (
        <Card className="space-y-2">
          <h2 className="text-lg font-semibold">{s.about}</h2>
          {/* The owner's own words, in the language they wrote, as plain text. */}
          <p lang={shop.about_lang ?? undefined} className="whitespace-pre-line [overflow-wrap:anywhere]">
            {shop.about}
          </p>
        </Card>
      ) : null}

      {shop.hours ? (
        <Card className="space-y-3">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-lg font-semibold">{s.hours}</h2>
            <span className="ms-auto">
              <OpenNow hours={shop.hours} locale={locale} t={{ openNow: s.openNow, closedNow: s.closedNow }} />
            </span>
          </div>
          <dl className="grid grid-cols-[minmax(0,auto)_minmax(0,1fr)] gap-x-4 gap-y-1.5">
            {DAYS.map((day) => {
              const hours = shop.hours?.[day] ?? null;
              return (
                <Fragment key={day}>
                  <dt className="font-medium">{s.days[day]}</dt>
                  <dd className={hours ? undefined : "text-muted"}>
                    {hours ? fill(s.timeRange, { opens: formatClockTime(hours.opens, locale), closes: formatClockTime(hours.closes, locale) }) : s.closed}
                  </dd>
                </Fragment>
              );
            })}
          </dl>
        </Card>
      ) : null}

      {shop.branches.length > 0 ? (
        <Card className="space-y-3">
          <h2 className="text-lg font-semibold">{s.branches}</h2>
          <ul className="space-y-3">
            {shop.branches.map((branch, index) => (
              <li key={index} className="flex items-start gap-3">
                <Icon name="pin" className="mt-0.5 size-5 shrink-0 text-muted" />
                <p className="min-w-0">
                  <span className="block font-semibold" lang={textLang(branch.name)}>
                    {branch.name}
                  </span>
                  <span className="block text-sm text-muted [overflow-wrap:anywhere]">
                    <span lang={textLang(branch.address)}>{branch.address}</span>
                    {`, ${[branch.city.name, branch.district?.name].filter(Boolean).join(", ")}`}
                  </span>
                </p>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}

      {seller ? <SellerAds seller={seller} here={here} locale={locale} t={t} now={now} headingId="shop-ads" /> : null}
    </div>
  );
}
