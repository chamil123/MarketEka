import Link from "next/link";
import type { ReactNode } from "react";
import { TrustFacts } from "@/components/trust/TrustFacts";
import { Banner } from "@/components/ui/Banner";
import { cx } from "@/components/ui/cx";
import { viewEvent } from "@/lib/analytics/events";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { formatDateTime } from "@/i18n/format";
import { formatPriceFor } from "@/lib/ads/price";
import { localePath } from "@/i18n/paths";
import { adPath } from "@/lib/ads/url";
import type { ConversationView as Data } from "@/lib/api/chat";

/**
 * One conversation (K-4-01, 09 §5.6): the other person and their trust facts ("New member" on a
 * young account, K-4-05), the ad as it is now, Marketeka's safety line, then the messages, oldest
 * first.
 *
 * A message is the member's own words: drawn as plain text, never as HTML, so a link in it is
 * never clickable (09 §5.6), and marked with the language it was written in. The member's own
 * messages are on the right with their mark: ✓ sent, ✓✓ delivered (it reached the other side's
 * app), ✓✓ seen (K-4-02), in words as well as ticks.
 *
 * `actions` is the header's "⋮ More" (report, block: K-4-07), given by the page.
 *
 * Under a message, the safety warnings it set off for this member (K-4-05: an advance payment, a
 * receipt, a link, a request for a code). The API decides which and words them in the member's
 * language, from the policy pack; the website never looks for trigger words itself.
 */
export function ConversationView({
  locale,
  t,
  data,
  olderHref,
  actions,
}: {
  locale: Locale;
  t: Dictionary;
  data: Data;
  olderHref: string | null;
  actions?: ReactNode;
}) {
  const c = t.chat;
  const other = data.other;
  // Where a warning's "Why?" and the advice lead: the safety centre's page for the ad's kind, or the centre.
  const safety = localePath(locale, data.safety_notice ? `/safety/${data.safety_notice.key}` : "/safety");

  return (
    <div className="space-y-4">
      <header className="space-y-2">
        <Link href={localePath(locale, "/messages")} className="inline-flex min-h-11 items-center gap-1 text-sm text-primary underline">
          <Icon name="chevronLeft" className="size-4" />
          {c.back}
        </Link>
        <h1 className="text-xl font-bold">
          {other?.verified_business ?? other?.name ?? t.ad.unnamed}
          <span className="font-normal text-muted"> · {other?.kind === "trader" ? t.ad.trader : t.ad.private}</span>
        </h1>
        {other ? (
          // How they answer buyers says something only about the seller (K-4-09).
          <TrustFacts facts={{ ...other, response: data.role === "buying" ? other.response : null }} locale={locale} t={t} />
        ) : null}
        {actions}

        {data.ad ? (
          <div className="flex items-center gap-3 rounded-xl border border-line p-2">
            {data.ad.photo ? (
              // A link from the API or the storage: not for Next.js's image optimiser.
              // eslint-disable-next-line @next/next/no-img-element
              <img src={data.ad.photo} alt="" width={64} height={48} className="h-12 w-16 shrink-0 rounded-lg bg-surface object-cover" />
            ) : null}
            <span className="min-w-0 flex-1">
              {data.ad.shown ? (
                <Link href={adPath(locale, data.ad.slug, data.ad.id)} className="block truncate font-semibold text-primary underline" lang={data.ad.text_lang ?? undefined}>
                  {data.ad.title}
                </Link>
              ) : (
                <span className="block truncate font-semibold" lang={data.ad.title ? (data.ad.text_lang ?? undefined) : undefined}>
                  {/* No title while the ad's words wait for review or were refused. */}
                  {data.ad.title || c.adEnded}
                </span>
              )}
              {data.ad.title ? (
                <span className="block text-sm text-muted">
                  {data.ad.available ? (data.ad.price ? formatPriceFor(data.ad.price, locale, t.ad.per) : null) : c.adEnded}
                </span>
              ) : null}
            </span>
          </div>
        ) : (
          <p className="text-sm text-muted">{c.adGone}</p>
        )}
      </header>

      <Banner tone="info">
        <p>{data.safety ?? c.safety}</p>
        {data.safety_notice ? (
          // The advice for the ad's kind (K-4-10), with its page in the safety centre.
          <p className="mt-1">
            {data.safety_notice.short}{" "}
            <Link href={safety} className="underline">
              {t.safety.more}
            </Link>
          </p>
        ) : null}
      </Banner>

      {olderHref ? (
        <p className="text-center">
          <Link href={olderHref} className="inline-flex min-h-11 items-center text-sm text-primary underline">
            {c.older}
          </Link>
        </p>
      ) : null}

      <ol className="space-y-2" aria-label={c.messagesLabel}>
        {data.messages.map((message) => (
          <li key={message.id} className={cx("flex flex-col gap-1", message.from_me ? "items-end" : "items-start")}>
            <div className={cx("max-w-[85%] rounded-2xl px-3 py-2", message.from_me ? "rounded-br-sm bg-primary-soft" : "rounded-bl-sm border border-line bg-bg")}>
              <span className="sr-only">{message.from_me ? c.fromMe : c.fromThem}</span>
              <p className="break-words whitespace-pre-wrap" lang={message.text_lang ?? undefined}>
                {message.body}
              </p>
              <p className="mt-1 text-right text-xs text-muted">
                {message.sent_at ? formatDateTime(message.sent_at, locale) : null}
                {message.from_me ? <Mark message={message} t={c} /> : null}
              </p>
            </div>
            <Warnings warnings={message.warnings} why={{ href: safety, label: t.safety.why }} />
            {/* One message the other person wrote can be reported on its own (K-4-08). */}
            {message.from_me ? null : (
              <Link href={`${localePath(locale, `/messages/${data.id}/report`)}?message=${message.id}`} className="inline-flex min-h-11 items-center text-xs text-muted underline">
                {c.reportMessage}
              </Link>
            )}
          </li>
        ))}
      </ol>
    </div>
  );
}

/**
 * The safety warnings under a message, as the API gave them: a note each, in amber with its icon
 * (never colour alone), read out after the message it belongs to. Each one shown is counted for
 * product analytics (K-4-25: are warnings read?).
 */
export function Warnings({ warnings, why }: { warnings: Data["messages"][number]["warnings"]; why?: { href: string; label: string } }) {
  if (warnings.length === 0) return null;
  return (
    <>
      {warnings.map((warning) => (
        <p key={warning.key} role="note" {...viewEvent("chat.warning_shown", { warning: warning.key })} className="flex max-w-[85%] items-start gap-2 rounded-xl bg-warning-soft px-3 py-2 text-sm text-warning">
          <Icon name="alert" className="mt-0.5 size-4" />
          <span>
            {warning.text}
            {why ? (
              <>
                {" "}
                <Link href={why.href} className="underline">
                  {why.label}
                </Link>
              </>
            ) : null}
          </span>
        </p>
      ))}
    </>
  );
}

/** Where one of the member's own messages is: sent, delivered to the other side's app, or seen. */
export function Mark({ message, t }: { message: Pick<Data["messages"][number], "delivered_at" | "read_at">; t: Dictionary["chat"] }) {
  const [ticks, words] = message.read_at ? ["✓✓", t.seen] : message.delivered_at ? ["✓✓", t.delivered] : ["✓", t.sent];
  return (
    <span className={message.read_at ? "text-primary" : undefined}>
      {" · "}
      <span aria-hidden="true">{ticks} </span>
      {words}
    </span>
  );
}
