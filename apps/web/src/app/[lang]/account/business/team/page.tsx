import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { TeamArea } from "@/components/account/TeamArea";
import { Skeleton } from "@/components/ui/Feedback";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business/team">): Promise<Metadata> {
  return pageMetadata(params, "/account/business/team", (lang) => getDictionary(lang).account.business.team.title, { robots: { index: false, follow: false } });
}

/**
 * A business's team (K-5-02, BIZ-03; 08 §10): the owner sees everyone with their role and masked
 * number, gives roles, removes people, invites by number and cancels invitations; a team member
 * sees their business and role, and may leave. The team is known only from the session, so it
 * streams in Suspense.
 */
export default async function TeamPage({ params }: PageProps<"/[lang]/account/business/team">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const team = t.account.business.team;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/business")} className="inline-block text-sm text-primary underline">
        {team.back}
      </Link>
      <h1 className="text-2xl font-bold">{team.title}</h1>
      <p className="text-muted">{team.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-24" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <TeamArea locale={lang} t={t} />
      </Suspense>
    </section>
  );
}
