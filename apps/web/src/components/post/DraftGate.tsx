import { notFound } from "next/navigation";
import type { ReactNode } from "react";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { isLocale, type Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { getDraft, type Draft } from "@/lib/api/posting";
import { signInPath } from "@/lib/auth/redirect";
import { PostSteps } from "./PostSteps";

/**
 * The frame of every step page of a draft: reads the draft for the visitor, and shows the
 * heading and the steps, or why the draft cannot be shown (signed out, posting paused, not
 * theirs). Reads params and cookies: render it inside <Suspense>.
 */
export async function DraftGate({
  params,
  step,
  path,
  children,
}: {
  params: Promise<{ lang: string; draft: string }>;
  /** The step to mark: a number, or one read from the draft (the next one to do). */
  step: number | ((draft: Draft) => number);
  path: string;
  children: (draft: Draft, locale: Locale, t: Dictionary) => ReactNode | Promise<ReactNode>;
}) {
  const { lang, draft: id } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const answer = await getDraft(lang, id);

  const current = answer.status === "ok" && typeof step === "function" ? step(answer.value) : typeof step === "number" ? step : 2;
  const heading = (
    <>
      {/* A draft that changes an ad (K-2-14) says so. */}
      <h1 className="text-2xl font-bold">{answer.status === "ok" && answer.value.listing_id ? t.post.editTitle : t.post.title}</h1>
      <PostSteps t={t} current={current} category={answer.status === "ok" ? answer.value.category.slug : undefined} />
    </>
  );

  if (answer.status === "missing") notFound();
  if (answer.status === "guest") {
    return (
      <>
        {heading}
        <Card className="space-y-4">
          <p>{t.post.signIn}</p>
          <ButtonLink href={signInPath(lang, localePath(lang, `/post/${id}${path}`))} size="lg" block>
            {t.account.signIn}
          </ButtonLink>
        </Card>
      </>
    );
  }
  if (answer.status !== "ok") {
    return (
      <>
        {heading}
        <Banner tone="caution" role="alert">
          {answer.status === "paused" ? t.post.paused : t.account.unavailable}
        </Banner>
      </>
    );
  }

  return (
    <>
      {heading}
      {await children(answer.value, lang, t)}
    </>
  );
}
