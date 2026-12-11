import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { ReportForm } from "@/components/chat/ReportForm";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import { Icon } from "@/components/ui/Icon";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { getConversation, isUlid } from "@/lib/api/chat";
import { getReportReasons } from "@/lib/api/reports";
import { signInPath } from "@/lib/auth/redirect";

// A member's own page: never indexed.
export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * Reporting the other person of a conversation (K-4-07, TRS-01, 09 §5.6 "⋮ Report"): what
 * happened, from the API's reasons, and what will happen to the report. Its own page rather than
 * a box over the conversation, so it works on any phone and its address can be shared with
 * support. The conversation and the session are known only at request time: it streams in
 * Suspense. With `?message=`, one message the other person wrote is reported, quoted at the top
 * (K-4-08); a message that is not theirs, or not among the latest, is left out.
 */
export default function ReportPage({ params, searchParams }: PageProps<"/[lang]/messages/[id]/report">) {
  return (
    <section className="mx-auto max-w-2xl space-y-4">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-10" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <Report params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Report({ params, searchParams }: { params: Promise<{ lang: string; id: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const [{ lang: locale, id }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(locale)) notFound();
  const t = getDictionary(locale);
  const c = t.chat;
  const conversation = localePath(locale, `/messages/${id}`);
  const [answer, reasons] = isUlid(id) ? await Promise.all([getConversation(locale, id), getReportReasons(locale)]) : ([{ status: "missing" }, null] as const);

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{c.guest}</p>
        <ButtonLink href={signInPath(locale, `${conversation}/report`)} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status === "missing") {
    return (
      <EmptyState
        icon="chat"
        title={c.missing}
        action={
          <ButtonLink href={localePath(locale, "/messages")} variant="secondary">
            {c.back}
          </ButtonLink>
        }
      />
    );
  }
  if (answer.status !== "ok" || reasons === null) {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "paused" ? c.paused : c.unavailable}
      </Banner>
    );
  }

  const data = answer.value;
  const name = data.other?.name ?? c.thisMember;
  const reported = typeof query.message === "string" ? data.messages.find((message) => message.id === query.message && !message.from_me) : undefined;

  return (
    <>
      <Link href={conversation} className="inline-flex min-h-11 items-center gap-1 text-sm text-primary underline">
        <Icon name="chevronLeft" className="size-4" />
        {c.backToConversation}
      </Link>
      <h1 className="text-xl font-bold">{fill(c.reportTitle, { name })}</h1>
      <p>{c.reportIntro}</p>
      {reported ? (
        <figure className="space-y-1">
          <figcaption className="text-sm font-semibold">{c.reportingMessage}</figcaption>
          <blockquote className="rounded-2xl rounded-bl-sm border border-line bg-bg px-3 py-2 break-words whitespace-pre-wrap" lang={reported.text_lang ?? undefined}>
            {reported.body}
          </blockquote>
        </figure>
      ) : null}
      <Card>
        <ReportForm
          locale={locale}
          target="conversation"
          id={data.id}
          message={reported?.id ?? null}
          name={name}
          reasons={reasons}
          canBlock={data.other !== null && !data.blocked_by_me}
          back={conversation}
          t={{ ...c, back: c.backToConversation, network: t.errors.network, unknown: t.errors.unknown }}
        />
      </Card>
      <p className="text-sm text-muted">{c.reportDanger}</p>
    </>
  );
}
