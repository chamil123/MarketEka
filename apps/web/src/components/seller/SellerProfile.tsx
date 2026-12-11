import Link from "next/link";
import { TrustFacts } from "@/components/trust/TrustFacts";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import type { SellerProfile as Seller } from "@/lib/api/sellers";
import { SellerAds } from "./SellerAds";

/**
 * A seller's public profile (K-2-13, ACC-05, FR-A6, 09 §3 `/{lang}/seller/{id}`): their name and
 * whether they sell privately or as a business, the same trust facts as on their ads (K-4-09),
 * "Report this member", and their live ads, the newest first, a page at a time. Nothing about the
 * visitor: the page is the same for everyone. A verified business has a shop page (K-5-03) while
 * business accounts are open (`shops`).
 */
export function SellerProfile({ seller, locale, t, now, shops = false }: { seller: Seller; locale: Locale; t: Dictionary; now: Date; shops?: boolean }) {
  const s = t.seller;
  const here = localePath(locale, `/seller/${seller.id}`);
  // A verified business goes by the name staff checked on its papers (K-5-01).
  const name = seller.verified_business ?? seller.name ?? t.ad.unnamed;

  return (
    <div className="space-y-5">
      <Card className="space-y-2">
        <h1 className="text-2xl font-bold">{name}</h1>
        <p className="text-sm text-muted">{seller.kind === "trader" ? t.ad.trader : t.ad.private}</p>
        <TrustFacts facts={seller} locale={locale} t={t} />
        {shops && seller.verified_business ? (
          <ButtonLink href={localePath(locale, `/shop/${seller.id}`)} variant="secondary" block>
            {t.shop.visit}
          </ButtonLink>
        ) : null}
        <p>
          <Link href={`${here}/report`} className="inline-flex min-h-11 items-center gap-2 text-sm text-muted underline">
            <Icon name="flag" className="size-4" />
            {s.report}
          </Link>
        </p>
      </Card>

      <SellerAds seller={seller} here={here} locale={locale} t={t} now={now} />
    </div>
  );
}
