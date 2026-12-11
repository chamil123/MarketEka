import { ButtonLink } from "@/components/ui/Button";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import type { SafetyTopicSummary } from "@/lib/api/safety";

/**
 * One safety line (09 §5.1): a topic's short advice with a link to its page, or without a topic
 * the general line and the safety centre.
 */
export function SafetyLine({ locale, t, topic }: { locale: Locale; t: Dictionary; topic?: SafetyTopicSummary | null }) {
  return (
    <div className="flex flex-col gap-4 rounded-2xl border border-line bg-surface p-5 sm:flex-row sm:items-center md:p-6">
      <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary-soft text-primary">
        <Icon name="shield" className="size-6" />
      </span>
      {topic ? (
        <p className="flex-1">
          <strong className="font-semibold">{topic.title}: </strong>
          {topic.short}
        </p>
      ) : (
        <p className="flex-1">{t.home.safety}</p>
      )}
      <ButtonLink href={localePath(locale, topic ? `/safety/${topic.key}` : "/safety")} variant="secondary" className="self-start sm:self-auto">
        {t.safety.more}
      </ButtonLink>
    </div>
  );
}
