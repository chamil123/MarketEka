import type { Metadata } from "next";
import Link from "next/link";
import type { ReactNode } from "react";
import { Suspense } from "react";
import { DiscardDraftButton } from "@/components/post/DiscardDraftButton";
import { DraftGate } from "@/components/post/DraftGate";
import { Badge } from "@/components/ui/Badge";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { fill } from "@/i18n/fill";
import { formatPriceFor } from "@/lib/ads/price";
import { localePath } from "@/i18n/paths";
import { photoProgress } from "@/lib/posting/photos";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/** The wizard step of each thing still to do (09 §5.5). */
const STEP_NUMBER: Record<string, number> = { photos: 2, details: 3, place: 4, check: 5 };

/**
 * An unfinished ad (K-2-02 to K-2-08): what is done, and the next step, from the API's list of
 * steps still to do (photos, details, place), then "Check and post". The draft's id is known
 * only at request time, so everything that reads it sits inside Suspense (Cache Components:
 * params without generateStaticParams are runtime data).
 */
export default function DraftPage({ params }: PageProps<"/[lang]/post/[draft]">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-6" />
            <Skeleton className="h-24" />
          </Card>
        }
      >
        <DraftGate params={params} step={(draft) => STEP_NUMBER[draft.missing[0] ?? "check"] ?? 5} path="">
          {(draft, locale, t) => {
            const step = (path: string) => localePath(locale, `/post/${draft.id}${path}`);
            const photos = photoProgress(draft);
            const ready = draft.photos.filter((photo) => photo.status === "ready");
            const labels: Record<string, string> = { photos: t.post.overview.toPhotos, details: t.post.overview.toDetails, place: t.post.overview.toPlace };
            const first = draft.missing[0];
            const next = first ? { href: step(`/${first}`), label: labels[first] ?? t.post.overview.toCheck } : { href: step("/check"), label: t.post.overview.toCheck };

            return (
              <>
                <Card className="divide-y divide-line">
                  <Row title={t.post.steps.what} done doneLabel={t.post.overview.done}>
                    <p className="font-medium">{[...draft.category.path, ...draft.values.slice(0, 2).map((v) => v.label)].join(" › ")}</p>
                    <p className="text-sm text-muted">{t.post.adTypes[draft.ad_type]}</p>
                  </Row>
                  <Row
                    title={t.post.steps.photos}
                    done={photos.enough && photos.ready > 0}
                    doneLabel={t.post.overview.done}
                    action={<ChangeLink href={step("/photos")} label={ready.length > 0 ? t.post.overview.change : t.post.overview.toPhotos} />}
                  >
                    {ready.length > 0 ? (
                      <div className="flex items-center gap-2">
                        {ready.slice(0, 4).map((photo, index) => (
                          // Signed links to the API or the storage: not for Next.js's image optimiser.
                          // eslint-disable-next-line @next/next/no-img-element
                          <img key={photo.id} src={photo.thumb_url ?? ""} alt={fill(t.post.photos.alt, { n: index + 1 })} width={64} height={48} className="h-12 w-16 rounded-md object-cover" />
                        ))}
                        <span className="text-sm text-muted">{fill(t.post.overview.photosCount, { count: ready.length })}</span>
                      </div>
                    ) : (
                      <p className="text-sm text-muted">{photos.min > 0 ? fill(t.post.overview.photosNeeded, { min: photos.min }) : t.post.overview.photosOptional}</p>
                    )}
                  </Row>
                  <Row
                    title={t.post.steps.details}
                    done={Boolean(draft.details)}
                    doneLabel={t.post.overview.done}
                    action={draft.details ? <ChangeLink href={step("/details")} label={t.post.overview.change} /> : null}
                  >
                    {draft.details ? (
                      <p>
                        {draft.details.title}
                        {draft.details.price ? ` · ${formatPriceFor(draft.details.price, locale, t.ad.per)}` : ""}
                      </p>
                    ) : null}
                  </Row>
                  <Row
                    title={t.post.steps.place}
                    done={Boolean(draft.place)}
                    doneLabel={t.post.overview.done}
                    action={draft.place ? <ChangeLink href={step("/place")} label={t.post.overview.change} /> : null}
                  >
                    {draft.place ? (
                      <p>
                        {draft.place.city.name}, {draft.place.district.name}
                        {draft.contact && draft.contact.phones.length > 0 ? ` · ${draft.contact.phones.join(", ")}` : ""}
                      </p>
                    ) : null}
                  </Row>
                  <Row
                    title={t.post.steps.check}
                    doneLabel={t.post.overview.done}
                    action={draft.missing.length === 0 ? <ChangeLink href={step("/check")} label={t.post.overview.toCheck} /> : null}
                  />
                </Card>

                <ButtonLink href={next.href} size="lg" block>
                  {next.label}
                </ButtonLink>
                <div className="flex flex-col gap-2 sm:flex-row">
                  {/* A change to an ad keeps its category and kind (K-2-14). */}
                  {draft.listing_id ? null : (
                    <ButtonLink href={localePath(locale, "/post")} variant="ghost">
                      {t.post.change}
                    </ButtonLink>
                  )}
                  <DiscardDraftButton locale={locale} id={draft.id} t={{ ...t.post, network: t.errors.network, unknown: t.errors.unknown }} />
                </div>
              </>
            );
          }}
        </DraftGate>
      </Suspense>
    </section>
  );
}

function Row({ title, done = false, doneLabel, action, children }: { title: string; done?: boolean; doneLabel: string; action?: ReactNode; children?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
      <div className="min-w-0 space-y-1">
        <p className="flex items-center gap-2 font-semibold">
          {title}
          {done ? <Badge tone="verified">{doneLabel}</Badge> : null}
        </p>
        {children}
      </div>
      {action}
    </div>
  );
}

function ChangeLink({ href, label }: { href: string; label: string }) {
  return (
    <Link href={href} className="text-primary underline">
      {label}
    </Link>
  );
}
