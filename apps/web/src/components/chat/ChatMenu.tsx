import Link from "next/link";
import { buttonClass } from "@/components/ui/Button";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { clickEvent } from "@/lib/analytics/events";
import { BlockButton } from "./BlockButton";

/**
 * "⋮ More" in a conversation's header (09 §5.6, K-4-07): report the other person, and block or
 * unblock them. A native disclosure, so it opens without the page's script; its actions show
 * below it rather than float over the messages.
 */
export function ChatMenu({
  locale,
  conversationId,
  name,
  canBlock,
  blockedByMe,
  warning,
  t,
}: {
  locale: Locale;
  conversationId: string;
  name: string;
  /** The other person still has an account to block. */
  canBlock: boolean;
  blockedByMe: boolean;
  /** The last safety warning the conversation showed, if any: opening Report after it is counted (K-4-25). */
  warning?: string;
  t: Dictionary["chat"] & { network: string; unknown: string };
}) {
  return (
    <details className="group">
      <summary className="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-xl px-2 text-sm text-primary hover:bg-surface [&::-webkit-details-marker]:hidden">
        <span aria-hidden="true" className="text-lg leading-none">
          ⋮
        </span>
        {t.more}
      </summary>
      <div className="mt-1 flex flex-wrap items-start gap-2 rounded-xl border border-line p-3">
        <Link
          href={localePath(locale, `/messages/${conversationId}/report`)}
          {...(warning ? clickEvent("chat.warning_report", { warning }) : {})}
          className={buttonClass({ variant: "secondary", size: "sm" })}
        >
          {t.report}
        </Link>
        {canBlock ? <BlockButton locale={locale} conversationId={conversationId} name={name} blocked={blockedByMe} t={t} /> : null}
      </div>
    </details>
  );
}
