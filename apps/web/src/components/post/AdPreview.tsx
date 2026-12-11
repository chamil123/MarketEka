import { Description } from "@/components/ad/Description";
import { Badge } from "@/components/ui/Badge";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPriceFor } from "@/lib/ads/price";
import type { Draft } from "@/lib/api/posting";

/**
 * A draft as buyers will see the ad (K-2-08, step 5): the photos, the title and price, the
 * place, the category's facts with their names in the page's language, the description, and
 * how to reach the seller. The ad page (K-2-12) will show the same parts.
 */
export function AdPreview({ draft, locale, t }: { draft: Draft; locale: Locale; t: Dictionary }) {
  const photos = draft.photos.filter((photo) => photo.status === "ready");
  const [cover, ...rest] = photos;
  const c = t.post.check;

  return (
    <article className="space-y-4" aria-label={draft.details?.title ?? t.post.title}>
      {cover ? (
        <div className="space-y-2">
          {/* Signed links to the API or the storage: not for Next.js's image optimiser. */}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={cover.url ?? cover.thumb_url ?? ""} alt={fill(t.post.photos.alt, { n: 1 })} className="aspect-[4/3] w-full rounded-xl bg-surface object-cover" />
          {rest.length > 0 ? (
            <div className="flex gap-2 overflow-x-auto">
              {rest.map((photo, index) => (
                // eslint-disable-next-line @next/next/no-img-element
                <img key={photo.id} src={photo.thumb_url ?? ""} alt={fill(t.post.photos.alt, { n: index + 2 })} loading="lazy" className="h-16 w-20 shrink-0 rounded-md object-cover" />
              ))}
            </div>
          ) : null}
        </div>
      ) : (
        <div className="flex aspect-[4/3] w-full items-center justify-center gap-2 rounded-xl bg-surface text-muted">
          <Icon name="image" className="size-8" />
          <span>{c.noPhotos}</span>
        </div>
      )}

      <div className="space-y-1">
        <h2 className="text-xl font-bold">{draft.details?.title}</h2>
        {draft.details?.price ? (
          <p className="flex flex-wrap items-center gap-2 text-lg font-bold">
            {formatPriceFor(draft.details.price, locale, t.ad.per)}
            {draft.details.negotiable ? <Badge>{c.negotiable}</Badge> : null}
          </p>
        ) : null}
        {draft.place ? (
          <p className="flex items-center gap-1 text-sm text-muted">
            <Icon name="pin" className="size-4" />
            {draft.place.city.name}, {draft.place.district.name}
          </p>
        ) : null}
      </div>

      {draft.values.length > 0 ? (
        <section className="space-y-2">
          <h3 className="font-semibold">{c.facts}</h3>
          <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            {draft.values
              .filter((value) => value.label !== "")
              .map((value) => (
                <div key={value.key} className="contents">
                  <dt className="text-muted">{value.field}</dt>
                  <dd className="font-medium">{value.label}</dd>
                </div>
              ))}
          </dl>
        </section>
      ) : null}

      {draft.details?.description ? (
        <section className="space-y-2">
          <h3 className="font-semibold">{c.description}</h3>
          <Description text={draft.details.description} className="space-y-2" />
        </section>
      ) : null}

      {draft.contact ? (
        <section className="space-y-2">
          <h3 className="font-semibold">{c.contact}</h3>
          <ul className="flex flex-wrap gap-2 text-sm">
            <li>
              <Badge icon="chat">{c.chat}</Badge>
            </li>
            {draft.contact.phones.map((phone) => (
              <li key={phone}>
                <Badge icon="phone">{phone}</Badge>
              </li>
            ))}
            {draft.contact.whatsapp ? (
              <li>
                <Badge icon="phone">{c.whatsapp}</Badge>
              </li>
            ) : null}
          </ul>
        </section>
      ) : null}
    </article>
  );
}
