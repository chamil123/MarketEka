import type { Metadata } from "next";
import { Suspense } from "react";
import { DraftGate } from "@/components/post/DraftGate";
import { PhotosStep } from "@/components/post/PhotosStep";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/** Step 2 of posting (K-2-05): the photos, reduced on the phone and uploaded with tries on a weak signal. */
export default function PhotosPage({ params }: PageProps<"/[lang]/post/[draft]/photos">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense fallback={<Loading />}>
        <DraftGate params={params} step={2} path="/photos">
          {(draft, locale, t) => (
            <Card>
              <p className="mb-4 text-sm text-muted">{draft.category.path.join(" › ")}</p>
              <PhotosStep locale={locale} draft={draft} t={{ ...t.post.photos, network: t.errors.network, unknown: t.errors.unknown }} />
            </Card>
          )}
        </DraftGate>
      </Suspense>
    </section>
  );
}

function Loading() {
  return (
    <Card className="space-y-3" aria-busy="true">
      <Skeleton className="h-6 w-2/3" />
      <Skeleton className="h-12" />
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Skeleton className="aspect-[4/3]" />
        <Skeleton className="aspect-[4/3]" />
      </div>
    </Card>
  );
}
