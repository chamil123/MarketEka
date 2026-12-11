import Link from 'next/link';
import { notFound } from 'next/navigation';
import { listAds } from '@/lib/ads';
import { DICT, isLocale } from '@/lib/dict';

export default async function Home({ params }: PageProps<'/[lang]'>) {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();
  const t = DICT[lang];
  const ads = await listAds();
  return (
    <main className="px-4 py-4">
      <h1 className="mb-3 text-xl font-bold">{t.sampleAds}</h1>
      <ul className="space-y-2">
        {ads.map((a) => (
          <li key={a.id}>
            <Link href={`/${lang}/ad/${a.slug}`} lang={a.textLang} className="block rounded-xl border border-line p-3 text-primary underline">
              {a.title}
            </Link>
          </li>
        ))}
      </ul>
    </main>
  );
}
