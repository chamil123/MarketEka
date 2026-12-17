import type { Metadata } from "next";
import { Suspense } from "react";
import { DetailsForm } from "@/components/post/DetailsForm";
import { DraftGate } from "@/components/post/DraftGate";
import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { getSiteMeta } from "@/lib/api/meta";
import { getCategoryForm } from "@/lib/api/posting";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/** Step 3 of posting (K-2-06): the details, generated from the category's form. */
export default function DetailsPage({ params }: PageProps<"/[lang]/post/[draft]/details">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense fallback={<Loading />}>
        <DraftGate params={params} step={3} path="/details">
          {async (draft, locale, t) => {
            const [form, meta] = await Promise.all([getCategoryForm(draft.category.slug, locale), getSiteMeta(locale)]);
            if (!form) {
              return (
                <Banner tone="caution" role="alert">
                  {t.account.unavailable}
                </Banner>
              );
            }

            return (
              <Card>
                <p className="mb-4 text-sm text-muted">{draft.category.path.join(" › ")}</p>
                <DetailsForm
                  locale={locale}
                  draft={draft}
                  form={form}
                  // Details suggested from the photos (D29): a new ad only, while the feature is on.
                  suggest={meta.features.ai_suggestions === true && draft.listing_id === null}
                  t={{ ...t.post.details, network: t.errors.network, unknown: t.errors.unknown, autosave: t.post.autosave }}
                />
              </Card>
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
      <Skeleton className="h-8 w-1/2" />
      <Skeleton className="h-12" />
      <Skeleton className="h-12" />
      <Skeleton className="h-12" />
    </Card>
  );
}
