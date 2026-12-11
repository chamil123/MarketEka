import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { getAd, getSimilar, listAds } from '@/lib/ads';
import { DICT, isLocale, type Locale } from '@/lib/dict';
import AdActions from '@/components/AdActions';
import ContactBar from '@/components/ContactBar';

// Three sample ads are prerendered. In production, popular ads would be listed
// here and the rest rendered on first visit, then cached until the ad changes.
export async function generateStaticParams() {
  const ads = await listAds();
  return ads.map((a) => ({ slug: a.slug }));
}

export async function generateMetadata({ params }: PageProps<'/[lang]/ad/[slug]'>): Promise<Metadata> {
  const { slug } = await params;
  const ad = await getAd(slug);
  return ad ? { title: `${ad.title} — Kshanika`, description: ad.description.slice(0, 150) } : {};
}

const rs = (n: number, lang: Locale) => `${lang === 'en' ? 'Rs.' : lang === 'si' ? 'රු.' : 'ரூ.'} ${n.toLocaleString('en-LK')}`;
const date = (iso: string, lang: Locale) =>
  new Intl.DateTimeFormat(lang === 'en' ? 'en-GB' : `${lang}-LK`, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Colombo' }).format(new Date(iso));
const img = (i: number, w: number) => `/img/p${i}-${w}.webp`;

export default async function AdPage({ params }: PageProps<'/[lang]/ad/[slug]'>) {
  const { lang, slug } = await params;
  if (!isLocale(lang)) notFound();
  const ad = await getAd(slug);
  if (!ad) notFound();
  const similar = await getSimilar(slug);
  const t = DICT[lang];
  const keyFacts = ad.facts.filter((f) => f.key);

  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': ad.category === 'vehicle' ? 'Car' : 'Product',
    name: ad.title,
    description: ad.description,
    image: ad.photos.map((p) => img(p, 1200)),
    offers: { '@type': 'Offer', price: ad.price, priceCurrency: 'LKR', availability: 'https://schema.org/InStock' },
  };

  return (
    <main>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, '\\u003c') }} />

      <nav aria-label="Breadcrumb" className="px-4 py-2 text-sm text-muted">
        {ad.categoryPath.map((c) => c[lang]).join(' › ')}
      </nav>

      <div className="relative">
        <div className="gallery bg-surface" tabIndex={0} aria-label={`${ad.photos.length} ${t.photo}`}>
          {ad.photos.map((p, i) => (
            <img
              key={i}
              src={img(p, 800)}
              srcSet={`${img(p, 480)} 480w, ${img(p, 800)} 800w, ${img(p, 1200)} 1200w`}
              sizes="(max-width: 672px) 100vw, 672px"
              width={800}
              height={600}
              alt={`${t.photo} ${i + 1} ${t.of} ${ad.photos.length}`}
              loading={i === 0 ? 'eager' : 'lazy'}
              fetchPriority={i === 0 ? 'high' : 'auto'}
              decoding={i === 0 ? 'sync' : 'async'}
              className="h-auto w-full"
            />
          ))}
        </div>
        <span className="absolute bottom-2 right-2 rounded-lg bg-black/70 px-2 py-1 text-xs text-white" lang="en">
          1 / {ad.photos.length}
        </span>
      </div>

      <section className="space-y-2 px-4 py-4">
        <h1 lang={ad.textLang} className="line-clamp-2 text-xl font-bold">
          {ad.title}
        </h1>
        <p className="text-2xl font-bold text-primary">
          {rs(ad.price, lang)}
          {ad.negotiable && <span className="ml-2 text-sm font-normal text-muted">· {t.negotiable}</span>}
        </p>
        <p className="text-sm text-muted">
          {ad.place[lang]} · {t.posted} {date(ad.postedAt, lang)} · {t.adId} {ad.id}
        </p>
        <p className="text-sm text-ok">
          ✔ {t.free} · {t.runsUntil} {date(ad.expiresAt, lang)}
        </p>
        <AdActions adId={ad.id} title={ad.title} labels={{ save: t.save, saved: t.saved, share: t.share }} />
      </section>

      <section className="border-t border-line px-4 py-4">
        <h2 className="mb-2 font-bold">{t.keyFacts}</h2>
        <dl className="grid grid-cols-2 gap-2">
          {keyFacts.map((f) => (
            <div key={f.label.en} className="rounded-xl border border-line p-2">
              <dt className="text-xs text-muted">{f.label[lang]}</dt>
              <dd className="font-semibold">{f.value[lang]}</dd>
            </div>
          ))}
        </dl>
        <details className="mt-3">
          <summary className="cursor-pointer py-2 text-primary">{t.allDetails}</summary>
          <dl>
            {ad.facts.map((f) => (
              <div key={f.label.en} className="flex justify-between border-b border-line py-2">
                <dt className="text-muted">{f.label[lang]}</dt>
                <dd>{f.value[lang]}</dd>
              </div>
            ))}
          </dl>
        </details>
      </section>

      <section className="border-t border-line px-4 py-4">
        <h2 className="font-bold">{t.description}</h2>
        <p className="mb-2 text-xs text-muted">{t.sellersWords}</p>
        <p lang={ad.textLang} className="whitespace-pre-line">
          {ad.description}
        </p>
      </section>

      <section className="border-t border-line px-4 py-4">
        <h2 className="mb-2 font-bold">{t.seller}</h2>
        <p className="font-semibold">
          <span lang={ad.textLang}>{ad.seller.name}</span> <span className="font-normal text-muted">· {t.privateSeller}</span>
        </p>
        <p className="text-sm text-ok">✔ {t.phoneVerified}</p>
        <p className="text-sm text-muted">
          {t.memberSince} {new Intl.DateTimeFormat(lang === 'en' ? 'en-GB' : `${lang}-LK`, { month: 'short', year: 'numeric' }).format(new Date(ad.seller.memberSince + '-01'))} · {ad.seller.liveAds} {t.liveAds}
        </p>
        <p className="text-sm text-muted">{t.replies}</p>
        <a href="#profile" className="mt-1 inline-block py-2 text-primary underline">
          {t.viewProfile} ›
        </a>
      </section>

      <aside className="mx-4 rounded-xl border border-warn-line bg-warn-bg p-3 text-warn-fg">
        <p className="font-bold">⚠ {t.safetyTitle}</p>
        <p>{ad.category === 'vehicle' ? t.safetyVehicle : t.safetyProperty}</p>
        <a href="#safety" className="inline-block py-2 underline">
          {t.checklist} ›
        </a>
      </aside>

      <section className="px-4 py-4">
        <h2 className="mb-2 font-bold">{t.similar}</h2>
        <ul className="grid grid-cols-2 gap-3">
          {similar.map((s, i) => (
            <li key={i}>
              <Link href={`/${lang}/ad/${s.slug}`} className="block overflow-hidden rounded-xl border border-line">
                <img
                  src={img(s.photo, 320)}
                  srcSet={`${img(s.photo, 320)} 320w, ${img(s.photo, 480)} 480w`}
                  sizes="(max-width: 672px) 50vw, 320px"
                  width={320}
                  height={240}
                  alt=""
                  loading="lazy"
                  decoding="async"
                  className="h-auto w-full"
                />
                <span className="block p-2">
                  <span lang={s.textLang} className="line-clamp-2 text-sm">
                    {s.title}
                  </span>
                  <span className="block font-bold">{rs(s.price, lang)}</span>
                  <span className="block text-xs text-muted">{s.place[lang]}</span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
        <a href="#report" className="mt-4 inline-block py-2 text-sm text-danger underline">
          {t.report}
        </a>
      </section>

      <ContactBar adId={ad.id} phone={ad.seller.phone} phoneMasked={ad.seller.phoneMasked} labels={{ chat: t.chat, call: t.call, whatsapp: t.whatsapp }} />
    </main>
  );
}
