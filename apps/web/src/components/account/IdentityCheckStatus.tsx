import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import type { IdentityCheck } from "@/lib/api/identity";

/**
 * Where the member's identity check stands, in plain words (K-5-10); a refusal says why and what
 * to do. Never the name, the number or the photo. Nothing is drawn until a paper was sent.
 */
export function IdentityCheckStatus({ check, locale, t }: { check: IdentityCheck; locale: Locale; t: Dictionary }) {
  const i = t.account.identity;
  const latest = check.check;
  if (latest === null) return null;

  return (
    <Card className="space-y-3">
      {check.checked ? (
        <p>
          <Badge tone="verified" icon="shield">
            {t.ad.idChecked}
          </Badge>
        </p>
      ) : null}
      <p>{i.status[latest.status]}</p>
      <p className="text-sm text-muted">
        {fill(i.paper, { document: latest.document_label })}
        {` · ${fill(i.sentOn, { date: formatDate(latest.sent_at, locale) })}`}
        {latest.decided_at ? ` · ${fill(i.checkedOn, { date: formatDate(latest.decided_at, locale) })}` : null}
      </p>
      {latest.status === "rejected" && latest.reason ? (
        <Banner tone="caution" title={latest.reason.label}>
          <span className="font-semibold">{i.whatToDo}:</span> {latest.reason.help}
        </Banner>
      ) : null}
      {latest.status === "rejected" && latest.note ? (
        <div className="space-y-1">
          <h2 className="text-sm font-semibold">{i.staffNote}</h2>
          <p className="whitespace-pre-line text-sm">{latest.note}</p>
        </div>
      ) : null}
    </Card>
  );
}
