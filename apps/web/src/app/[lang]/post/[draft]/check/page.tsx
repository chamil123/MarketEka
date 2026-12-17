import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { AdPreview } from "@/components/post/AdPreview";
import { DraftGate } from "@/components/post/DraftGate";
import { PostLater } from "@/components/post/PostLater";
import { SubmitDraftButton } from "@/components/post/SubmitDraftButton";
import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { getQuote } from "@/lib/api/posting";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/** Where each unfinished step is done. */
const STEPS = { photos: "/photos", details: "/details", place: "/place" } as const;

/**
 * Step 5 of posting (K-2-08, 09 §5.5): the ad as buyers will see it, what posting means now
 * (free, until when, how it is reviewed and how long that takes), and "Post ad", or "Post later"
 * at a chosen time (K-5-07). The API checks everything again when it is pressed, or at that time.
 */
export default function CheckPage({ params }: PageProps<"/[lang]/post/[draft]/check">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense fallback={<Loading />}>
        <DraftGate params={params} step={5} path="/check">
          {async (draft, locale, t) => {
            const c = t.post.check;
            const step = (path: string) => localePath(locale, `/post/${draft.id}${path}`);
            const missing = draft.missing.filter((name): name is keyof typeof STEPS => name in STEPS);

            if (missing.length > 0) {
              return (
                <Banner tone="caution" title={c.missing} role="status">
                  <ul className="list-disc space-y-1 ps-5">
                    {missing.map((name) => (
                      <li key={name}>
                        <Link href={step(STEPS[name])} className="text-primary underline">
                          {t.post.steps[name]}
                        </Link>
                      </li>
                    ))}
                  </ul>
                </Banner>
              );
            }

            const quote = await getQuote(locale, draft.category.slug, draft.ad_type);

            return (
              <>
                <p>{c.intro}</p>
                <Card>
                  <AdPreview draft={draft} locale={locale} t={t} />
                  <p className="mt-4 flex flex-wrap gap-x-4 gap-y-1 border-t border-line pt-3 text-sm">
                    {(["photos", "details", "place"] as const).map((name) => (
                      <Link key={name} href={step(STEPS[name])} className="text-primary underline">
                        {c.change}: {t.post.steps[name]}
                      </Link>
                    ))}
                  </p>
                </Card>

                {quote.status === "ok" ? (
                  <>
                    <Banner tone="success" title={t.post.free} role="status">
                      <p>{fill(t.post.runs, { days: quote.value.lifetime_days, date: formatDate(quote.value.expires_on, locale) })}</p>
                      <p>{fill(quote.value.review === "always_manual" ? c.reviewManual : c.reviewRisk, { minutes: quote.value.review_minutes })}</p>
                    </Banner>
                    {draft.listing_id ? <p className="text-sm text-muted">{c.changeNote}</p> : null}
                    <SubmitDraftButton locale={locale} draftId={draft.id} category={draft.category.slug} change={draft.listing_id !== null} t={{ ...c, network: t.errors.network, unknown: t.errors.unknown }} />
                    {/* Post later (K-5-07): new ads only; a change to an ad is saved at once. */}
                    {draft.listing_id ? null : <PostLater locale={locale} draftId={draft.id} schedule={draft.schedule} t={{ ...c, network: t.errors.network, unknown: t.errors.unknown }} />}
                  </>
                ) : (
                  <Banner tone="caution" role="alert">
                    {quote.status === "refused" ? quote.message : t.account.unavailable}
                  </Banner>
                )}
              </>
            );
          }}
        </DraftGate>
      </Suspense>
    </section>
  );
}

function Loading() {
  return (
    <Card className="space-y-3" aria-busy="true">
      <Skeleton className="aspect-[4/3]" />
      <Skeleton className="h-8 w-2/3" />
      <Skeleton className="h-24" />
    </Card>
  );
}
