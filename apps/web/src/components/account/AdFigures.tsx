import { Icon, type IconName } from "@/components/ui/Icon";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";
import type { MyListing } from "@/lib/api/posting";

type Figures = MyListing["stats"];
type Text = Dictionary["account"]["myAds"]["figures"];

/**
 * An ad's figures for its seller (K-4-16, BIZ-04; 09 §5.9 "👁 312 📞 6 💬 3 ♡ 14"): views, numbers
 * shown, WhatsApp opened, chats and saves since it was posted, each with its word, and its views
 * on each of the last 7 days as small bars, read out as numbers. Every seller gets them, free.
 */
export function AdFigures({ stats, t, detailed = false }: { stats: Figures; t: Text; detailed?: boolean }) {
  const items: { key: keyof Omit<Figures, "days">; icon: IconName | null }[] = [
    { key: "views", icon: "eye" },
    { key: "reveals", icon: "phone" },
    { key: "whatsapp", icon: null },
    { key: "chats", icon: "chat" },
    { key: "saves", icon: "heart" },
  ];
  const counts = stats.days.map((day) => day.views);
  const most = Math.max(1, ...counts);

  return (
    <div className="space-y-2">
      <dl className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
        {items.map(({ key, icon }) => (
          <div key={key} className="flex items-center gap-1">
            {icon ? <Icon name={icon} className="size-4 text-muted" /> : null}
            <dt className="text-muted">{t[key]}</dt>
            <dd className="font-semibold">{formatCount(stats[key])}</dd>
          </div>
        ))}
      </dl>
      <div className="flex items-end gap-2 text-xs text-muted">
        <svg role="img" aria-label={fill(t.weekLabel, { counts: counts.join(", ") })} viewBox="0 0 70 20" width={70} height={20} className="shrink-0 text-primary">
          {counts.map((count, index) => {
            const height = count === 0 ? 1 : Math.max(2, Math.round((count / most) * 20));
            return <rect key={stats.days[index].date} x={index * 10 + 1} y={20 - height} width={8} height={height} rx={1} fill="currentColor" opacity={count === 0 ? 0.3 : 1} />;
          })}
        </svg>
        <span aria-hidden="true">{t.week}</span>
      </div>
      {detailed ? <p className="text-xs text-muted">{t.note}</p> : null}
    </div>
  );
}
