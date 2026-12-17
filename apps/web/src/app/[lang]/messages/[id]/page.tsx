import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { BlockButton } from "@/components/chat/BlockButton";
import { ChatMenu } from "@/components/chat/ChatMenu";
import { LiveChat, MarkConversationRead } from "@/components/chat/ChatLive";
import { Composer } from "@/components/chat/Composer";
import { ConversationView } from "@/components/chat/ConversationView";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { getChatLive, getConversation, isUlid } from "@/lib/api/chat";
import { getSiteMeta } from "@/lib/api/meta";
import { signInPath } from "@/lib/auth/redirect";

// A member's own page: never indexed. Its id is known only at request time, so the metadata
// cannot read it (Cache Components: params without generateStaticParams are runtime data).
export const metadata: Metadata = { robots: { index: false, follow: false } };

/** How often an open conversation asks for new messages when they are not delivered live (K-4-01). */
const REFRESH_MS = 10_000;

/**
 * One conversation (K-4-01, 09 §5.6). Its id and the session are known only at request time, so
 * everything that reads them streams in Suspense, as the draft pages do. The newest messages show
 * by default; ?before={message} shows the page before it.
 *
 * Blocked (K-4-07): the one who blocked reads why they cannot write, with "Unblock"; the one
 * blocked reads only that the member cannot be reached, as when an account is closed.
 */
export default function ConversationPage({ params, searchParams }: PageProps<"/[lang]/messages/[id]">) {
  return (
    <section className="mx-auto max-w-2xl space-y-4">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-24" />
            <Skeleton className="h-16" />
            <Skeleton className="h-16" />
          </div>
        }
      >
        <Conversation params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Conversation({
  params,
  searchParams,
}: {
  params: Promise<{ lang: string; id: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { lang: locale, id } = await params;
  if (!isLocale(locale)) notFound();
  const t = getDictionary(locale);
  const query = await searchParams;
  const c = t.chat;
  const here = localePath(locale, `/messages/${id}`);
  const before = typeof query.before === "string" && isUlid(query.before) ? query.before : undefined;
  const [answer, live] = isUlid(id) ? await Promise.all([getConversation(locale, id, before), getChatLive(locale)]) : ([{ status: "missing" }, null] as const);

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{c.guest}</p>
        <ButtonLink href={signInPath(locale, here)} size="lg" block>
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
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "paused" ? c.paused : c.unavailable}
      </Banner>
    );
  }

  const data = answer.value;
  const oldest = data.messages[0];
  const newest = data.messages.at(-1);
  const olderHref = data.has_more && oldest ? `${here}?before=${oldest.id}` : null;
  const canWrite = data.status === "open" && data.other?.reachable === true;
  const name = data.other?.name ?? c.thisMember;
  const text = { ...c, network: t.errors.network, unknown: t.errors.unknown };
  // A photo only once the other person has written (the API holds the rule; an older page may hold their message).
  const features = canWrite ? (await getSiteMeta(locale)).features : {};
  const photos = canWrite && (data.has_more || data.messages.some((m) => !m.by_us)) && features.chat_images === true;
  // An offer (K-5-13) only while the ad is on the site; an open one can be answered while the conversation can be written in.
  const offers = canWrite && features.chat_offers === true;

  return (
    <>
      <ConversationView
        locale={locale}
        t={t}
        data={data}
        olderHref={olderHref}
        answerOffers={offers && !before}
        actions={<ChatMenu locale={locale} conversationId={data.id} name={name} canBlock={data.other !== null} blockedByMe={data.blocked_by_me} warning={data.messages.flatMap((m) => m.warnings).at(-1)?.key} t={text} />}
      />

      {before ? (
        // An older page: no writing or refreshing here, only the way back to the newest messages.
        <p className="text-center">
          <Link href={here} className="inline-flex min-h-11 items-center text-sm text-primary underline">
            {c.newest}
          </Link>
        </p>
      ) : (
        <>
          {data.status === "blocked" && data.blocked_by_me ? (
            <Banner tone="caution" action={<BlockButton locale={locale} conversationId={data.id} name={name} blocked t={text} />}>
              {fill(c.blocked, { name })}
            </Banner>
          ) : data.status === "blocked" ? (
            <Banner tone="caution">{c.unreachable}</Banner>
          ) : data.status !== "open" ? (
            <Banner tone="caution">{c.closed}</Banner>
          ) : !canWrite ? (
            <Banner tone="caution">{c.unreachable}</Banner>
          ) : (
            <Composer locale={locale} conversationId={data.id} known={data.messages.flatMap((m) => (m.client_key ? [m.client_key] : []))} side={data.role} photos={photos} offers={offers && data.ad?.available === true} t={{ ...c, unknown: t.errors.unknown }} />
          )}
          <MarkConversationRead locale={locale} conversationId={data.id} latest={data.unread > 0 && newest ? newest.id : null} />
          <LiveChat locale={locale} live={live} every={REFRESH_MS} conversationId={data.id} />
        </>
      )}
    </>
  );
}
