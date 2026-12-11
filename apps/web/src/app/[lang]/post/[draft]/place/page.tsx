import type { Metadata } from "next";
import { Suspense } from "react";
import { DraftGate } from "@/components/post/DraftGate";
import { PlaceContactForm } from "@/components/post/PlaceContactForm";
import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { getDistricts } from "@/lib/api/places";
import { getPhones } from "@/lib/api/posting";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/** Step 4 of posting (K-2-07): where the item is, and how buyers reach the seller. */
export default function PlacePage({ params }: PageProps<"/[lang]/post/[draft]/place">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <Skeleton className="h-12" />
            <Skeleton className="h-24" />
          </Card>
        }
      >
        <DraftGate params={params} step={4} path="/place">
          {async (draft, locale, t) => {
            const [districts, phones] = await Promise.all([getDistricts(locale), getPhones(locale)]);
            if (phones === null) {
              return (
                <Banner tone="caution" role="alert">
                  {t.account.unavailable}
                </Banner>
              );
            }

            return (
              <Card>
                <PlaceContactForm
                  locale={locale}
                  draft={draft}
                  districts={districts}
                  phones={phones}
                  t={{
                    ...t.post.place,
                    title: t.post.steps.place,
                    save: t.post.details.save,
                    saving: t.post.details.saving,
                    fix: t.post.details.fix,
                    autosave: t.post.autosave,
                    neverShare: t.signIn.neverShare,
                    phoneInvalid: t.signIn.phoneInvalid,
                    phoneVerified: t.post.place.verified,
                    network: t.errors.network,
                    unknown: t.errors.unknown,
                    verify: { ...t.account.data.verify, neverShare: t.signIn.neverShare, network: t.errors.network, unknown: t.errors.unknown },
                  }}
                />
              </Card>
            );
          }}
        </DraftGate>
      </Suspense>
    </section>
  );
}
