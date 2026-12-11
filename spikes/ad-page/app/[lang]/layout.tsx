import type { Metadata, Viewport } from 'next';
import { Noto_Sans, Noto_Sans_Sinhala, Noto_Sans_Tamil } from 'next/font/google';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { DICT, LOCALES, LOCALE_NAMES, isLocale } from '@/lib/dict';
import '../globals.css';

// Fonts are self-hosted by next/font. They are only downloaded by the browser
// when WEBFONT=1 was set at build time (the class below); otherwise the page
// uses the phone's own Sinhala and Tamil fonts. The spike measures both.
const noto = Noto_Sans({ subsets: ['latin'], variable: '--font-noto', display: 'swap', preload: false });
const notoSi = Noto_Sans_Sinhala({ subsets: ['sinhala'], variable: '--font-noto-si', display: 'swap', preload: false });
const notoTa = Noto_Sans_Tamil({ subsets: ['tamil'], variable: '--font-noto-ta', display: 'swap', preload: false });
const WEBFONT = process.env.WEBFONT === '1';

export const metadata: Metadata = { title: 'Kshanika — prototype', icons: { icon: '/favicon.svg' } };
export const viewport: Viewport = { width: 'device-width', initialScale: 1, themeColor: '#0f766e' };

export function generateStaticParams() {
  return LOCALES.map((lang) => ({ lang }));
}

export default async function RootLayout({ children, params }: LayoutProps<'/[lang]'>) {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();
  const t = DICT[lang];
  return (
    <html lang={lang} className={`${noto.variable} ${notoSi.variable} ${notoTa.variable} ${WEBFONT ? 'webfont' : ''}`}>
      <body className="mx-auto min-h-screen max-w-2xl pb-24">
        <header className="flex items-center justify-between border-b border-line px-4 py-2">
          <Link href={`/${lang}`} className="text-lg font-bold text-primary">
            {t.brand}
          </Link>
          <nav aria-label="Language" className="flex gap-3 text-sm">
            {LOCALES.map((l) => (
              <span key={l} lang={l} className={l === lang ? 'font-bold text-fg' : 'text-muted'}>
                {LOCALE_NAMES[l]}
              </span>
            ))}
          </nav>
        </header>
        {children}
      </body>
    </html>
  );
}
