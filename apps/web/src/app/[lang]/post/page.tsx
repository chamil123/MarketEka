import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { CategoryPicker } from "@/components/post/CategoryPicker";
import { PostSteps } from "@/components/post/PostSteps";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getConsents } from "@/lib/api/me";
import { getCategoryTree, getDrafts } from "@/lib/api/posting";
import { signInPath } from "@/lib/auth/redirect";
import { fill } from "@/i18n/fill";
import { formatRelative } from "@/i18n/format";

export async function generateMetadata({ params }: PageProps<"/[lang]/post">): Promise<Metadata> {
  return pageMetadata(params, "/post", (lang) => getDictionary(lang).post.title, { robots: { index: false, follow: true } });
}

/**
 * Posting, step 1 (K-2-02, 09 §5.5): what the ad is about. The heading and steps are static; what
 * the member may do here (signed in, terms accepted, drafts to continue) streams in.
 */
export default async function PostPage({ params }: PageProps<"/[lang]/post">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <h1 className="text-2xl font-bold">{t.post.title}</h1>
      <PostSteps t={t} current={1} />
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-12" />
            <Skeleton className="h-24" />
          </Card>
        }
      >
        <Start locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function Start({ locale, t }: { locale: Locale; t: Dictionary }) {
  const [drafts, consents, tree] = await Promise.all([getDrafts(locale), getConsents(locale), getCategoryTree(locale)]);

  if (drafts.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.post.signIn}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/post"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (drafts.status === "paused") {
    return <Banner tone="caution">{t.post.paused}</Banner>;
  }
  if (drafts.status !== "ok" || consents.status !== "member") {
    return (
      <Banner tone="caution" role="alert">
        {t.account.unavailable}
      </Banner>
    );
  }
  if (consents.consents.pending.length > 0) {
    const accept = `${localePath(locale, "/account/terms")}?next=${encodeURIComponent(localePath(locale, "/post"))}`;
    return (
      <Banner tone="caution" title={t.accept.title} action={<ButtonLink href={accept}>{t.accept.read}</ButtonLink>}>
        {t.accept.intro}
      </Banner>
    );
  }

  return (
    <div className="space-y-6">
      {drafts.value.length > 0 ? (
        <Card className="space-y-3">
          <h2 className="font-semibold">{t.post.drafts}</h2>
          <ul className="divide-y divide-line">
            {drafts.value.map((draft) => (
              <li key={draft.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <span>
                  <span className="block font-medium">{[...draft.category.path, ...draft.values.map((v) => v.label)].join(" › ")}</span>
                  <span className="block text-sm text-muted">
                    {t.post.adTypes[draft.ad_type]}
                    {draft.updated_at ? ` · ${fill(t.post.draftSaved, { time: formatRelative(draft.updated_at, locale, new Date()) })}` : ""}
                  </span>
                </span>
                <Link href={localePath(locale, `/post/${draft.id}`)} className="text-primary underline">
                  {t.post.draftContinue}
                </Link>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}
      <Card>
        <CategoryPicker
          locale={locale}
          tree={tree}
          t={{
            ...t.post,
            network: t.errors.network,
            unknown: t.errors.unknown,
            neverShare: t.signIn.neverShare,
            phoneInvalid: t.signIn.phoneInvalid,
            verify: { ...t.account.data.verify, neverShare: t.signIn.neverShare, network: t.errors.network, unknown: t.errors.unknown },
          }}
        />
      </Card>
    </div>
  );
}
