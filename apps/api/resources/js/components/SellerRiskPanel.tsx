import { signedPoints, type SellerRisk } from '@/lib/moderation';
import { useT } from '@/lib/useT';

const bandClass: Record<SellerRisk['band'], string> = {
    low: 'text-sm',
    medium: 'text-sm font-medium text-amber-800 dark:text-amber-300',
    high: 'text-sm font-medium text-red-800 dark:text-red-300',
};

/**
 * A seller's risk score (K-7-10): points from plain rules, with every line that counted. It tells
 * staff where to look; nothing on this panel acts, and nothing here is shown to the member.
 */
export default function SellerRiskPanel({ risk, heading: Heading = 'h2' }: { risk: SellerRisk; heading?: 'h2' | 'h3' }) {
    const t = useT();

    return (
        <>
            <Heading className={Heading === 'h2' ? 'font-semibold' : 'pt-2 font-medium'}>{t('members.risk.title')}</Heading>
            <p className={bandClass[risk.band]}>{t('members.risk.score', { score: risk.score, band: t(`members.risk.bands.${risk.band}`) })}</p>
            {risk.lines.length > 0 ? (
                <ul className="list-disc ps-5 text-sm">
                    {risk.lines.map((line) => (
                        <li key={line.factor}>
                            {line.text} <span className="text-slate-600 dark:text-slate-400">({signedPoints(line.points)})</span>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm">{t('members.risk.none')}</p>
            )}
            <p className="text-xs text-slate-500">{t('members.risk.intro')}</p>
        </>
    );
}
