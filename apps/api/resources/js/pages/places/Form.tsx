import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { buttonClass, choices, fieldLabel, linkClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Place = {
    id: number;
    slug: string;
    level: string;
    parent: { id: number; name: string } | null;
    name_en: string;
    name_si: string;
    name_ta: string;
    aliases: string[];
    postcode: string | null;
    lat: string | null;
    lng: string | null;
    status: string;
    child_level: string | null;
    children: number;
    live_listing_count: number;
};

type Props = {
    /** Null when adding a place. */
    place: Place | null;
    parent?: { id: number; name: string; level: string; child_level: string };
    statuses: string[];
    urls: { submit: string; back: string; add_child?: string | null; children?: string | null; parent?: string | null };
};

export default function PlaceForm({ place, parent, statuses, urls }: Props) {
    const t = useT();
    const form = useForm({
        slug: '',
        name_en: place?.name_en ?? '',
        name_si: place?.name_si ?? '',
        name_ta: place?.name_ta ?? '',
        aliases: place?.aliases ?? [],
        postcode: place?.postcode ?? '',
        lat: place?.lat ?? '',
        lng: place?.lng ?? '',
        status: place?.status ?? 'active',
    });

    const title = place === null ? t('catalogue.places.new_title', { parent: parent?.name ?? '' }) : place.name_en;
    const fields: Field[] = [
        ...(place === null ? [{ name: 'slug', label: fieldLabel(t, 'slug'), help: `${t('catalogue.places.slug_help')} ${t('catalogue.unchangeable')}.`, maxLength: 96 }] : []),
        { name: 'name_en', label: fieldLabel(t, 'name_en'), width: 'third', lang: 'en', maxLength: 96 },
        { name: 'name_si', label: fieldLabel(t, 'name_si'), width: 'third', lang: 'si', maxLength: 96 },
        { name: 'name_ta', label: fieldLabel(t, 'name_ta'), width: 'third', lang: 'ta', maxLength: 96 },
        { name: 'aliases', label: fieldLabel(t, 'aliases'), type: 'lines', help: t('catalogue.lines_help') },
        { name: 'postcode', label: fieldLabel(t, 'postcode'), width: 'third', inputMode: 'numeric', maxLength: 5 },
        { name: 'lat', label: fieldLabel(t, 'lat'), width: 'third', inputMode: 'decimal' },
        { name: 'lng', label: fieldLabel(t, 'lng'), width: 'third', inputMode: 'decimal' },
        ...(place === null
            ? []
            : [{ name: 'status', label: fieldLabel(t, 'status'), type: 'select' as const, options: choices(t, 'catalogue.statuses', statuses), help: t('catalogue.status_help') }]),
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>

            {place !== null && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'slug')}</dt>
                    <dd className="font-mono">{place.slug}</dd>
                    <dt className="text-slate-600 dark:text-slate-400">{t('catalogue.places.level')}</dt>
                    <dd>{t(`catalogue.places.levels.${place.level}`)}</dd>
                    {place.parent !== null && urls.parent && (
                        <>
                            <dt className="text-slate-600 dark:text-slate-400">{t('catalogue.places.inside')}</dt>
                            <dd>
                                <Link href={urls.parent} className={linkClass}>
                                    {place.parent.name}
                                </Link>
                            </dd>
                        </>
                    )}
                    <dt className="text-slate-600 dark:text-slate-400">{t('catalogue.places.children')}</dt>
                    <dd>{place.children}</dd>
                    <dd className="col-span-2 text-slate-600 dark:text-slate-400">{t('catalogue.places.listings', { count: place.live_listing_count })}</dd>
                </dl>
            )}
            {place !== null && (
                <div className="flex flex-wrap gap-2">
                    {urls.add_child && (
                        <Link href={urls.add_child} className={buttonClass}>
                            {t('catalogue.places.add_child')}
                        </Link>
                    )}
                    {urls.children && (
                        <Link href={urls.children} className={buttonClass}>
                            {t('catalogue.places.show_children')}
                        </Link>
                    )}
                </div>
            )}

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={place === null ? t('catalogue.create') : t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                />
            </section>
        </>
    );
}
