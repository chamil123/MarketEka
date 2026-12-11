import Link from "next/link";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import type { SafetyTopic, SafetyTopicSummary } from "@/lib/api/safety";

/**
 * The safety centre (K-4-10, BUY-07; 09 §3 `/{lang}/safety`): what Marketeka never does (BR11,
 * BR14), so that anyone who claims otherwise is known for a scammer; the advice for each kind of
 * ad, from the policy pack; how to report; and the police number.
 */
export function SafetyCentre({ topics, locale, t }: { topics: SafetyTopicSummary[]; locale: Locale; t: Dictionary }) {
  const s = t.safety;

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-bold">{s.title}</h1>
      <p>{s.intro}</p>

      <Card className="space-y-2">
        <h2 className="font-semibold">{s.neverTitle}</h2>
        <ul className="space-y-1">
          {[s.neverCode, s.neverLink, s.neverMoney].map((never) => (
            <li key={never} className="flex items-start gap-2">
              <Icon name="ban" className="mt-0.5 size-5 shrink-0 text-danger" />
              <span>{never}</span>
            </li>
          ))}
        </ul>
      </Card>

      <section className="space-y-3" aria-labelledby="safety-topics">
        <h2 id="safety-topics" className="text-lg font-semibold">
          {s.topics}
        </h2>
        <ul className="space-y-2">
          {topics.map((topic) => (
            <li key={topic.key}>
              <Link href={localePath(locale, `/safety/${topic.key}`)} className="block rounded-xl border border-line p-3 transition-colors duration-150 hover:border-muted">
                <span className="flex items-center justify-between gap-2 font-semibold text-primary">
                  {topic.title}
                  <Icon name="chevronRight" className="size-4 shrink-0" />
                </span>
                <span className="mt-1 block text-sm text-muted">{topic.short}</span>
              </Link>
            </li>
          ))}
        </ul>
      </section>

      <p>{fill(s.report, { ad: t.ad.report, chat: t.chat.report })}</p>
      <p className="font-semibold">{t.chat.reportDanger}</p>
    </div>
  );
}

/** One topic of the safety centre: its short advice, then its checklist "Before you pay". */
export function SafetyTopicView({ topic, locale, t }: { topic: SafetyTopic; locale: Locale; t: Dictionary }) {
  const s = t.safety;

  return (
    <div className="space-y-5">
      <Link href={localePath(locale, "/safety")} className="inline-flex min-h-11 items-center gap-1 text-sm text-primary underline">
        <Icon name="chevronLeft" className="size-4" />
        {s.backToCentre}
      </Link>
      <h1 className="text-2xl font-bold">{topic.title}</h1>
      <p className="text-lg">{topic.short}</p>
      {topic.checklist.length > 0 ? (
        <section className="space-y-2" aria-labelledby="safety-checklist">
          <h2 id="safety-checklist" className="font-semibold">
            {s.checklist}
          </h2>
          <ol className="list-decimal space-y-2 ps-6">
            {topic.checklist.map((item) => (
              <li key={item}>{item}</li>
            ))}
          </ol>
        </section>
      ) : null}
      <p>{fill(s.report, { ad: t.ad.report, chat: t.chat.report })}</p>
      <p className="font-semibold">{t.chat.reportDanger}</p>
    </div>
  );
}
