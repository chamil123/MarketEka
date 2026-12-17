import Link from "next/link";
import { cx } from "@/components/ui/cx";
import { EmptyState } from "@/components/ui/Feedback";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatRelative } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { INBOX_BOXES, type Inbox as InboxData, type InboxBox } from "@/lib/api/chat";

/** The inbox's address: /{lang}/messages, with its box and page in the query. */
export function inboxHref(locale: Locale, box: InboxBox, page = 1): string {
  const query = new URLSearchParams({ ...(box !== "all" ? { box } : {}), ...(page > 1 ? { page: String(page) } : {}) }).toString();
  return `${localePath(locale, "/messages")}${query ? `?${query}` : ""}`;
}

/**
 * The member's conversations (K-4-01, 09 §5.6): the boxes (all, buying, selling, unread), then a
 * row per conversation with the ad's photo and title, the other person ("New member" on a young
 * account, K-4-05), the start of the last message in its own language, how long ago, and the
 * unread count in words. A business's conversation says, on its team's side, for which business
 * (K-5-04).
 */
export function Inbox({ locale, t, box, inbox, now }: { locale: Locale; t: Dictionary; box: InboxBox; inbox: InboxData; now: Date }) {
  const c = t.chat;

  return (
    <div className="space-y-4">
      <nav aria-label={c.boxesLabel}>
        <ul className="flex gap-2 overflow-x-auto pb-1 text-sm">
          {INBOX_BOXES.map((item) => (
            <li key={item} className="shrink-0">
              <Link
                href={inboxHref(locale, item)}
                aria-current={item === box ? "page" : undefined}
                className={cx("inline-flex min-h-11 items-center rounded-full border px-4", item === box ? "border-primary bg-primary-soft font-semibold text-primary" : "border-line")}
              >
                {c.boxes[item]}
                {item === "unread" && inbox.unread > 0 ? ` ${inbox.unread}` : ""}
              </Link>
            </li>
          ))}
        </ul>
      </nav>

      {inbox.conversations.length === 0 ? (
        <EmptyState icon="chat" title={box === "all" ? c.empty : c.emptyBox} />
      ) : (
        <ul className="divide-y divide-line rounded-xl border border-line">
          {inbox.conversations.map((conversation) => (
            <li key={conversation.id}>
              <Link href={localePath(locale, `/messages/${conversation.id}`)} className="flex gap-3 p-3 hover:bg-surface">
                {conversation.ad?.photo ? (
                  // A link from the API or the storage: not for Next.js's image optimiser.
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={conversation.ad.photo} alt="" width={64} height={48} loading="lazy" className="h-12 w-16 shrink-0 rounded-lg bg-surface object-cover" />
                ) : (
                  <span className="flex h-12 w-16 shrink-0 items-center justify-center rounded-lg bg-surface text-muted">
                    <Icon name="image" />
                  </span>
                )}
                <span className="min-w-0 flex-1 space-y-0.5">
                  <span className="flex items-baseline justify-between gap-2">
                    <span className={cx("truncate", conversation.unread > 0 && "font-semibold")} lang={conversation.ad?.text_lang ?? undefined}>
                      {conversation.ad?.title || c.adGone}
                    </span>
                    {conversation.last_message_at ? <span className="shrink-0 text-xs text-muted">{formatRelative(conversation.last_message_at, locale, now)}</span> : null}
                  </span>
                  <span className="block truncate text-sm text-muted">
                    {conversation.other?.name ?? t.ad.unnamed} · {conversation.role === "buying" ? c.buying : c.selling}
                    {/* A business's conversation, on its team's side (K-5-04). */}
                    {conversation.business ? <span> · {fill(c.forBusiness, { business: conversation.business })}</span> : null}
                    {conversation.other?.new_member ? <span className="font-semibold text-warning"> · {c.newMember}</span> : null}
                    {conversation.status === "blocked" ? <span> · {c.blockedLabel}</span> : null}
                  </span>
                  {conversation.last_message ? (
                    <span className="flex items-center justify-between gap-2 text-sm">
                      <span className="truncate">
                        {conversation.last_message.from_me ? c.you : ""}
                        {conversation.last_message.kind === "image" ? <span>{c.photo.label}</span> : conversation.last_message.kind === "offer" || conversation.last_message.kind === "offer_answer" ? <span>{c.offer.label}</span> : <span lang={conversation.last_message.text_lang ?? undefined}>{conversation.last_message.body}</span>}
                      </span>
                      {conversation.unread > 0 ? (
                        <span className="shrink-0 rounded-full bg-primary px-2 text-xs font-semibold text-on-primary">
                          <span aria-hidden="true">{conversation.unread}</span>
                          <span className="sr-only">{fill(c.unread, { count: conversation.unread })}</span>
                        </span>
                      ) : null}
                    </span>
                  ) : null}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}

      {inbox.lastPage > 1 ? (
        <nav className="flex justify-between text-sm" aria-label={c.pages}>
          {inbox.page > 1 ? <Link href={inboxHref(locale, box, inbox.page - 1)} className="inline-flex min-h-11 items-center text-primary underline">{t.search.previous}</Link> : <span />}
          {inbox.page < inbox.lastPage ? <Link href={inboxHref(locale, box, inbox.page + 1)} className="inline-flex min-h-11 items-center text-primary underline">{t.search.next}</Link> : null}
        </nav>
      ) : null}
    </div>
  );
}
