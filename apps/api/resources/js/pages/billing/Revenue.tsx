import { Head } from '@inertiajs/react';
import { useT } from '@/lib/useT';

type Month = {
    month: string;
    sales: string;
    refunded: string;
    net: string;
    tax: string;
    fees: string;
    payments: number;
    refunds: number;
    /** nothing was recorded in the month */
    empty: boolean;
};

type Props = {
    months: Month[];
    total: Omit<Month, 'month' | 'empty'>;
    /** the market's time zone, which decides where a month begins */
    timezone: string;
};

/**
 * Revenue by month (K-6-12, ADM-07), read from the ledger only: what members paid without tax,
 * what was given back, what is left, the tax collected and the gateway's fees. Figures only:
 * nothing here can be changed. A month is a calendar month in the market's time.
 */
export default function Revenue({ months, total, timezone }: Props) {
    const t = useT();
    const head = 'px-3 py-2 text-right font-medium';
    const cell = 'px-3 py-2 text-right tabular-nums';
    const columns = ['sales', 'refunded', 'net', 'tax', 'fees', 'payments', 'refunds'] as const;

    return (
        <>
            <Head title={t('billing.revenue_title')} />
            <div className="space-y-1">
                <h1 className="text-2xl font-semibold">{t('billing.revenue_title')}</h1>
                <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.revenue_intro', { timezone })}</p>
            </div>

            <div className="mt-4 overflow-x-auto rounded-md border border-slate-200 dark:border-slate-700">
                <table className="w-full text-sm">
                    <caption className="sr-only">{t('billing.revenue_title')}</caption>
                    <thead className="bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        <tr>
                            <th scope="col" className="px-3 py-2 text-left font-medium">
                                {t('billing.revenue.month')}
                            </th>
                            {columns.map((column) => (
                                <th key={column} scope="col" className={head}>
                                    {t(`billing.revenue.${column}`)}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {months.map((row) => (
                            <tr key={row.month} className={`border-t border-slate-200 dark:border-slate-700 ${row.empty ? 'text-slate-500 dark:text-slate-400' : ''}`}>
                                <th scope="row" className="px-3 py-2 text-left font-medium tabular-nums">
                                    {row.month}
                                </th>
                                {columns.map((column) => (
                                    <td key={column} className={`${cell} ${column === 'net' ? 'font-semibold' : ''}`}>
                                        {row[column]}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr className="border-t-2 border-slate-300 font-semibold dark:border-slate-600">
                            <th scope="row" className="px-3 py-2 text-left">
                                {t('billing.revenue.total', { count: months.length })}
                            </th>
                            {columns.map((column) => (
                                <td key={column} className={cell}>
                                    {total[column]}
                                </td>
                            ))}
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p className="mt-3 max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.revenue_note')}</p>
        </>
    );
}
