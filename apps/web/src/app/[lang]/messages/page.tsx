import type { Metadata } from "next";
import { Suspense } from "react";
import { LiveChat } from "@/components/chat/ChatLive";
import { Inbox } from "@/components/chat/Inbox";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getChatLive, getInbox, INBOX_BOXES } from "@/lib/api/chat";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/messages">): Promise<Metadata> {
  return pageMetadata(params, "/messages", (lang) => getDictionary(lang).chat.title, { robots: { index: false, follow: false } });
}

/** How often the open inbox asks for new conversations when they are not delivered live (K-4-01). */
const REFRESH_MS = 30_000;

/**
 * The inbox (K-4-01, 09 §5.6): the member's conversations, the latest first, in the boxes All ·
 * Buying · Selling · Unread. It reads the session, so it streams in Suspense; never indexed.
 */
export default async function MessagesPage({ params, searchParams }: PageProps<"/[lang]/messages">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <h1 className="text-2xl font-bold">{t.chat.title}</h1>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-11" />
            <Skeleton className="h-20" />
            <Skeleton className="h-20" />
          </div>
        }
      >
        <Conversations locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Conversations({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const query = await searchParams;
  const box = INBOX_BOXES.find((b) => b === query.box) ?? "all";
  const page = Math.max(1, Number(query.page) || 1);
  const [answer, live] = await Promise.all([getInbox(locale, box, page), getChatLive(locale)]);
  const c = t.chat;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{c.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/messages"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "paused" ? c.paused : c.unavailable}
      </Banner>
    );
  }

  return (
    <>
      <Inbox locale={locale} t={t} box={box} inbox={answer.value} now={new Date()} />
      <LiveChat locale={locale} live={live} every={REFRESH_MS} />
    </>
  );
}
