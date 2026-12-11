import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import type { Dictionary } from "@/i18n/dictionaries";
import type { RuleGroup } from "@/lib/api/rules";

/**
 * The posting rules (K-2-18, BR7) by group. Each rule has its code as an anchor (#C04), so an ad
 * returned under it can link straight to it.
 */
export function RulesList({ groups, t }: { groups: RuleGroup[]; t: Dictionary["rules"] }) {
  if (groups.length === 0) {
    return (
      <Banner tone="caution" role="alert">
        {t.unavailable}
      </Banner>
    );
  }

  return (
    <div className="space-y-8">
      <nav aria-label={t.groups}>
        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
          {groups.map((group) => (
            <li key={group.key}>
              <a href={`#group-${group.key}`} className="text-primary underline">
                {group.name}
              </a>
            </li>
          ))}
        </ul>
      </nav>
      {groups.map((group) => (
        <section key={group.key} id={`group-${group.key}`} className="space-y-3" aria-labelledby={`group-${group.key}-title`}>
          <h2 id={`group-${group.key}-title`} className="text-xl font-bold">
            {group.name}
          </h2>
          {group.rules.map((rule) => (
            <Card key={rule.code} id={rule.code} className="scroll-mt-20 space-y-2">
              <h3 className="font-semibold">
                <span className="me-2 font-mono text-muted">{rule.code}</span>
                {rule.title}
              </h3>
              <p>{rule.explanation}</p>
              {rule.fix_hint ? (
                <p className="text-sm">
                  <span className="font-semibold">{rule.decision === "return" ? t.fix : t.then}</span> {rule.fix_hint}
                </p>
              ) : null}
            </Card>
          ))}
        </section>
      ))}
    </div>
  );
}
