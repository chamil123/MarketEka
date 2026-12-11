import { Deferred, Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import FormPreview from '@/components/FormPreview';
import IconDrawing from '@/components/IconDrawing';
import FormBuilder from '@/kit/FormBuilder';
import { buttonClass, choices, fieldLabel, linkClass } from '@/lib/catalogue';
import type { IconDrawing as Drawing } from '@/lib/icons';
import type { PreviewForm } from '@/lib/preview';
import { useT } from '@/lib/useT';

type Field = {
    id: number;
    url: string;
    move: string;
    attribute_key: string;
    label: string;
    type: string;
    group: string;
    required_for_types: string[];
    is_filterable: boolean;
    show_on_card: boolean;
    status: string;
};

type Category = {
    id: number;
    key: string;
    slug: string;
    parent: { id: number; name: string } | null;
    name_en: string;
    name_si: string;
    name_ta: string;
    icon: string | null;
    position: number;
    status: string;
    allowed_ad_types: string[];
    review_mode: string;
    required_verification: string;
    price_required: boolean;
    price_min: number | null;
    price_max: number | null;
    free_active_ads_private: number | null;
    ad_lifetime_days: number;
    photo_min: number;
    photo_max: number;
    safety_notice_id: number | null;
    fields: Field[];
};

type Props = {
    category: Category;
    choices: {
        statuses: string[];
        ad_types: string[];
        review_modes: string[];
        verifications: string[];
        safety_notices: { id: number; key: string; name: string }[];
        /** The icon set: staff choose a drawing, never draw one. */
        icons: Drawing[];
        attributes: { id: number; key: string; label: string; type: string }[];
    };
    /** Loaded after the page (a deferred prop). */
    preview?: PreviewForm | null;
    urls: { submit: string; add_field: string; preview: string; parent: string | null; back: string };
};

export default function CategoryEdit({ category, choices: options, preview, urls }: Props) {
    const t = useT();
    const [adding, setAdding] = useState('');
    const form = useForm({
        name_en: category.name_en,
        name_si: category.name_si,
        name_ta: category.name_ta,
        icon: category.icon,
        position: String(category.position),
        status: category.status,
        allowed_ad_types: category.allowed_ad_types,
        review_mode: category.review_mode,
        required_verification: category.required_verification,
        price_required: category.price_required,
        price_min: category.price_min === null ? '' : String(category.price_min),
        price_max: category.price_max === null ? '' : String(category.price_max),
        free_active_ads_private: category.free_active_ads_private === null ? '' : String(category.free_active_ads_private),
        ad_lifetime_days: String(category.ad_lifetime_days),
        photo_min: String(category.photo_min),
        photo_max: String(category.photo_max),
        safety_notice_id: category.safety_notice_id === null ? null : String(category.safety_notice_id),
    });

    const move = (field: Field, direction: 'up' | 'down') => router.post(field.move, { direction }, { preserveScroll: true });

    return (
        <>
            <Head title={category.name_en} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{category.name_en}</h1>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'key')}</dt>
                <dd className="font-mono">{category.key}</dd>
                <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'slug')}</dt>
                <dd className="font-mono">{category.slug}</dd>
                {category.parent !== null && urls.parent !== null && (
                    <>
                        <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'parent_id')}</dt>
                        <dd>
                            <Link href={urls.parent} className={linkClass}>
                                {category.parent.name}
                            </Link>
                        </dd>
                    </>
                )}
            </dl>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={[
                        { name: 'names', label: t('catalogue.names'), type: 'heading' },
                        { name: 'name_en', label: fieldLabel(t, 'name_en'), width: 'third', lang: 'en', maxLength: 96 },
                        { name: 'name_si', label: fieldLabel(t, 'name_si'), width: 'third', lang: 'si', maxLength: 96 },
                        { name: 'name_ta', label: fieldLabel(t, 'name_ta'), width: 'third', lang: 'ta', maxLength: 96 },
                        {
                            name: 'icon',
                            label: t('catalogue.categories.icon'),
                            type: 'tiles',
                            empty: t('catalogue.categories.icon_none'),
                            options: options.icons.map((icon) => ({ value: icon.key, label: icon.label, visual: <IconDrawing drawing={icon} /> })),
                            help: t('catalogue.categories.icon_help'),
                        },
                        { name: 'rules', label: t('catalogue.categories.rules'), type: 'heading' },
                        { name: 'status', label: fieldLabel(t, 'status'), type: 'select', width: 'half', options: choices(t, 'catalogue.statuses', options.statuses), help: t('catalogue.status_help') },
                        { name: 'position', label: fieldLabel(t, 'position'), type: 'number', width: 'half' },
                        { name: 'allowed_ad_types', label: fieldLabel(t, 'allowed_ad_types'), type: 'checkboxes', options: choices(t, 'catalogue.categories.ad_types', options.ad_types) },
                        { name: 'review_mode', label: fieldLabel(t, 'review_mode'), type: 'select', width: 'half', options: choices(t, 'catalogue.categories.review_modes', options.review_modes) },
                        {
                            name: 'required_verification',
                            label: fieldLabel(t, 'required_verification'),
                            type: 'select',
                            width: 'half',
                            options: choices(t, 'catalogue.categories.verifications', options.verifications),
                        },
                        { name: 'price_required', label: fieldLabel(t, 'price_required'), type: 'checkbox' },
                        { name: 'price_min', label: fieldLabel(t, 'price_min'), type: 'number', width: 'half', inputMode: 'numeric', help: t('catalogue.categories.price_help') },
                        { name: 'price_max', label: fieldLabel(t, 'price_max'), type: 'number', width: 'half', inputMode: 'numeric' },
                        { name: 'ad_lifetime_days', label: fieldLabel(t, 'ad_lifetime_days'), type: 'number', width: 'third' },
                        { name: 'photo_min', label: fieldLabel(t, 'photo_min'), type: 'number', width: 'third' },
                        { name: 'photo_max', label: fieldLabel(t, 'photo_max'), type: 'number', width: 'third' },
                        {
                            name: 'free_active_ads_private',
                            label: fieldLabel(t, 'free_active_ads_private'),
                            type: 'number',
                            width: 'half',
                            help: t('catalogue.categories.free_help'),
                        },
                        {
                            name: 'safety_notice_id',
                            label: fieldLabel(t, 'safety_notice_id'),
                            type: 'select',
                            width: 'half',
                            empty: t('catalogue.none'),
                            options: options.safety_notices.map((n) => ({ value: String(n.id), label: n.name })),
                        },
                    ]}
                    submitLabel={t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                />
            </section>

            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{t('catalogue.categories.form')}</h2>
                <p className="text-sm text-slate-600 dark:text-slate-400">{t('catalogue.categories.form_help')}</p>
                <div className="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">{t('catalogue.categories.form')}</caption>
                        <thead className="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                {(['label', 'group', 'required', 'filter', 'card', 'status', 'order'] as const).map((column) => (
                                    <th key={column} scope="col" className="px-3 py-2 font-semibold">
                                        {t(`catalogue.categories.field_columns.${column}`)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {category.fields.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-3 py-6 text-center text-slate-500">
                                        {t('catalogue.categories.no_fields')}
                                    </td>
                                </tr>
                            )}
                            {category.fields.map((field, index) => (
                                <tr key={field.id} className={`border-b border-slate-100 last:border-0 dark:border-slate-800 ${field.status !== 'active' ? 'opacity-60' : ''}`}>
                                    <td className="px-3 py-2">
                                        <Link href={field.url} className={linkClass}>
                                            {field.label}
                                        </Link>
                                        <div className="font-mono text-xs text-slate-500">{field.attribute_key}</div>
                                    </td>
                                    <td className="px-3 py-2">{t(`catalogue.groups.${field.group}`)}</td>
                                    <td className="px-3 py-2">{field.required_for_types.map((a) => t(`catalogue.categories.ad_types.${a}`)).join(', ')}</td>
                                    <td className="px-3 py-2">{field.is_filterable ? t('catalogue.yes') : t('catalogue.no')}</td>
                                    <td className="px-3 py-2">{field.show_on_card ? t('catalogue.yes') : t('catalogue.no')}</td>
                                    <td className="px-3 py-2">{t(`catalogue.statuses.${field.status}`)}</td>
                                    <td className="px-3 py-2 whitespace-nowrap">
                                        <button type="button" disabled={index === 0} onClick={() => move(field, 'up')} className="px-1 disabled:opacity-30" aria-label={t('catalogue.categories.move_up')} title={t('catalogue.categories.move_up')}>
                                            ▲
                                        </button>
                                        <button
                                            type="button"
                                            disabled={index === category.fields.length - 1}
                                            onClick={() => move(field, 'down')}
                                            className="px-1 disabled:opacity-30"
                                            aria-label={t('catalogue.categories.move_down')}
                                            title={t('catalogue.categories.move_down')}
                                        >
                                            ▼
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (adding !== '') router.post(urls.add_field, { attribute_id: Number(adding) }, { preserveScroll: true, onSuccess: () => setAdding('') });
                    }}
                >
                    <label className="sr-only" htmlFor="add-field">
                        {t('catalogue.categories.choose_attribute')}
                    </label>
                    <select
                        id="add-field"
                        value={adding}
                        onChange={(e) => setAdding(e.target.value)}
                        className="min-w-64 rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none text-sm dark:border-slate-700 dark:bg-slate-900"
                    >
                        <option value="">{t('catalogue.categories.choose_attribute')}</option>
                        {options.attributes.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.label} ({a.key})
                            </option>
                        ))}
                    </select>
                    <button type="submit" disabled={adding === ''} className={`${buttonClass} disabled:opacity-40`}>
                        {t('catalogue.categories.add_field')}
                    </button>
                </form>
            </section>

            <section className="space-y-3">
                <h2 className="text-lg font-semibold">{t('catalogue.preview.title')}</h2>
                <p className="text-sm text-slate-600 dark:text-slate-400">{t('catalogue.preview.help')}</p>
                <Deferred data="preview" fallback={<p className="text-sm">{t('catalogue.preview.loading')}</p>}>
                    {preview ? <FormPreview key={JSON.stringify(preview.fields.map((f) => f.key))} form={preview} url={urls.preview} /> : <></>}
                </Deferred>
            </section>
        </>
    );
}
