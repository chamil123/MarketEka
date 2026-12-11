import { plainDescription } from "./description";
import type { Ad } from "@/lib/api/ads";
import { breadcrumbJsonLd, type Crumb } from "@/lib/seo/crumbs";

/** The site's address, for absolute links in structured data. */
export function siteUrl(): string {
  return (process.env.SITE_URL ?? "http://localhost:3000").replace(/\/$/, "");
}

/**
 * The catalogue's conditions as schema.org names them. "condition" is one of the ad's fixed
 * columns, shared by every category that asks it (07 §2), not a category's own field. A value not
 * here is left out of the Offer.
 */
const CONDITIONS: Record<string, string> = {
  new: "https://schema.org/NewCondition",
  used: "https://schema.org/UsedCondition",
  reconditioned: "https://schema.org/RefurbishedCondition",
  refurbished: "https://schema.org/RefurbishedCondition",
};

/**
 * Structured data for an ad page (12 §3.2, K-3-15): a Product with its Offer (price, currency,
 * availability, condition, and the seller as a Person, or an Organization for a business), and
 * the breadcrumb the page shows. It says only what the page shows: `sellerName` is the name on
 * the page ("A Marketeka member" when none is given). Vehicle and property types (Car,
 * RealEstateListing) need the category to say which it is, as catalogue data; until then every
 * ad is a Product [A].
 */
export function adStructuredData(ad: Ad, url: string, crumbs: Crumb[], site: string, sellerName: string): Record<string, unknown>[] {
  const images = ad.photos.map((photo) => photo.full).filter((image): image is string => Boolean(image));
  const condition = ad.condition ? CONDITIONS[ad.condition] : undefined;
  const product: Record<string, unknown> = {
    "@context": "https://schema.org",
    "@type": "Product",
    name: ad.title,
    description: plainDescription(ad.description).slice(0, 500),
    url,
    ...(images.length > 0 ? { image: images } : {}),
    ...(ad.price
      ? {
          offers: {
            "@type": "Offer",
            // Whole rupees; the API counts in cents.
            price: Math.round(ad.price.amount_minor / 100),
            priceCurrency: ad.price.currency,
            availability: ad.available ? "https://schema.org/InStock" : "https://schema.org/SoldOut",
            ...(condition ? { itemCondition: condition } : {}),
            seller: { "@type": ad.seller.kind === "trader" ? "Organization" : "Person", name: sellerName },
            url,
          },
        }
      : {}),
  };

  return [product, breadcrumbJsonLd(crumbs, site)];
}

/** JSON for a <script> element: "<" is escaped, so the seller's text cannot close the script. */
export function scriptJson(data: unknown): string {
  return JSON.stringify(data).replace(/</g, "\\u003c");
}
