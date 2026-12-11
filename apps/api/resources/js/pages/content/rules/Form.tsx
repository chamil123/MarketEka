import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { fieldLabel, linkClass } from '@/lib/catalogue';
import { languageFields, languageValues, type TextSpec } from '@/lib/content';
import { useT } from '@/lib/useT';

type Rule = Record<string, unknown> & {
    id: number;
    code: string;
    group_name: string;
    decision: string;
    severity: string;
    fixable: boolean;
    status: string;
    updated_at: string | null;
};

type Props = {
    rule: Rule;
    urls: { submit: string; back: string; view: string };
};

/**
 * The wording of one posting rule (K-4-21, ADM-05): its title, why, and how to fix an ad, in each
 * language, changed with a reason. What the rule does is shown, not changed: that is the policy
 * pack's.
 */
export default function RuleTextForm({ rule, urls }: Props) {
    const t = useT();
    const texts = rule.fixable ? ['title', 'explanation', 'fix_hint'] : ['title', 'explanation'];
    const form = useForm<Record<string, string>>({ ...languageValues<string>(texts, rule, ''), reason: '' });

    const specs: TextSpec[] = [
        { name: 'title', maxLength: 160 },
        { name: 'explanation', type: 'textarea', rows: 3, maxLength: 2000 },
        ...(rule.fixable ? [{ name: 'fix_hint', type: 'textarea' as const, rows: 3, maxLength: 1000 }] : []),
    ];
    const fields: Field[] = [
        ...languageFields(t, specs),
        { name: 'heading_reason', label: fieldLabel(t, 'reason'), type: 'heading' },
        { name: 'reason', label: fieldLabel(t, 'reason'), type: 'textarea', rows: 2, maxLength: 500, help: t('content.rules.reason_help') },
    ];
    const title = `${rule.code} · ${String(rule.title_en)}`;

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className={linkClass}>
                {t('content.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>
            <dl className="grid max-w-3xl grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-4">
                <div>
                    <dt className="text-slate-500">{t('content.rules.group')}</dt>
                    <dd>{rule.group_name}</dd>
                </div>
                <div>
                    <dt className="text-slate-500">{t('content.rules.decision')}</dt>
                    <dd>{t(`content.rules.decisions.${rule.decision}`)}</dd>
                </div>
                <div>
                    <dt className="text-slate-500">{t('content.rules.severity')}</dt>
                    <dd>{t(`content.rules.severities.${rule.severity}`)}</dd>
                </div>
                <div>
                    <dt className="text-slate-500">{t('content.status')}</dt>
                    <dd>{t(`content.statuses.${rule.status}`)}</dd>
                </div>
            </dl>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">
                {t('content.rules.intro')}
                {!rule.fixable && ` ${t('content.rules.no_fix')}`}{' '}
                <a href={urls.view} className={linkClass} target="_blank" rel="noreferrer">
                    {t('content.pages.view')}
                </a>
            </p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder form={form} fields={fields} submitLabel={t('catalogue.save')} onSubmit={() => form.post(urls.submit, { preserveScroll: true })} />
            </section>
        </>
    );
}
