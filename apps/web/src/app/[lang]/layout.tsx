import type { Metadata, Viewport } from "next";
import localFont from "next/font/local";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { OfflineNote } from "@/components/pwa/AppParts";
import { BottomNav, BottomNavLinks } from "@/components/shell/Navigation";
import { navItems } from "@/components/shell/nav";
import { SiteNotice } from "@/components/shell/SiteNotice";
import { SiteFooter } from "@/components/shell/SiteFooter";
import { TopBar } from "@/components/shell/TopBar";
import { ToastProvider } from "@/components/ui/Toast";
import { isLocale, LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { appScript } from "@/lib/pwa/saver";

/** Where product analytics go (K-4-25): our own API, never anyone else. */
const EVENTS_URL = `${(process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000").replace(/\/$/, "")}/api/v1/events`;
import "../globals.css";

/**
 * The one web font of the public pages (decision D22): Plus Jakarta Sans ExtraBold, English letters
 * only (one 12 KB file, src/fonts, SIL Open Font License), for English headings. globals.css uses it
 * on English pages only, so Sinhala and Tamil pages never download it; body text everywhere stays
 * in the phone's own fonts. Not preloaded, for the same reason: the browser fetches it when an
 * English heading needs it, and shows the heading at once in a fallback sized to match.
 */
const headingFont = localFont({
  src: "../../fonts/plus-jakarta-sans-latin-800-normal.woff2",
  weight: "800",
  style: "normal",
  display: "swap",
  preload: false,
  variable: "--font-jakarta",
  adjustFontFallback: "Arial",
  // English letters, digits and punctuation only: a heading in Sinhala or Tamil never asks for the file.
  declarations: [
    {
      prop: "unicode-range",
      value: "U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD",
    },
  ],
});

export function generateStaticParams() {
  return LOCALES.map((lang) => ({ lang }));
}

export async function generateMetadata({ params }: LayoutProps<"/[lang]">): Promise<Metadata> {
  const { lang } = await params;
  if (!isLocale(lang)) return {};
  const t = getDictionary(lang);

  return {
    metadataBase: new URL(process.env.SITE_URL ?? "http://localhost:3000"),
    title: { default: t.brand, template: `%s · ${t.brand}` },
    description: t.tagline,
    icons: {
      icon: [{ url: "/favicon.ico" }, { url: "/icons/icon.svg", type: "image/svg+xml" }],
      apple: "/icons/apple-touch-icon.png",
    },
    // The installable web app (K-4-23): one manifest a language, so the app opens in it.
    manifest: `/${lang}/manifest.webmanifest`,
    appleWebApp: { capable: true, title: t.brand, statusBarStyle: "default" },
  };
}

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  // Lets the bottom bar sit above the phone's home indicator (env(safe-area-inset-bottom)).
  viewportFit: "cover",
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#ffffff" },
    { media: "(prefers-color-scheme: dark)", color: "#0e0e1b" },
  ],
};

/**
 * The shell of every public page (K-1-10): top bar, the site notice, the page, and the phone's
 * bottom bar. Nothing here reads cookies or the session, so the shell is prerendered once per
 * language; pages that need the member read it inside their own Suspense boundary.
 */
export default async function RootLayout({ children, params }: LayoutProps<"/[lang]">) {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const items = navItems(lang, t.nav);

  return (
    // data-saver and data-offline are set on <html> by the app script before React runs (K-4-23).
    <html lang={lang} className={headingFont.variable} suppressHydrationWarning>
      <body className="flex min-h-dvh flex-col">
        {/* First in the page, before any photo: data saver decides which photos load. */}
        <script dangerouslySetInnerHTML={{ __html: appScript(process.env.NODE_ENV === "production", EVENTS_URL) }} />
        <a
          href="#main"
          className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-xl focus:bg-bg focus:px-4 focus:py-2"
        >
          {t.skipToContent}
        </a>
        <TopBar locale={lang} t={t} items={items} />
        <SiteNotice locale={lang} />
        <OfflineNote text={t.pwa.offline} />
        <ToastProvider closeLabel={t.common.close}>
          {/* At least a screen tall: pages read at request time stream in after a short placeholder,
              and a footer already on screen would jump down when they arrive (layout shift, CLS
              0.13 to 0.19 in the lab run of 9 Dec 2026). svh, not dvh: the phone's address bar
              hiding must not move it either. */}
          <main id="main" className="mx-auto min-h-svh w-full max-w-6xl flex-1 px-4 pt-6 pb-28 md:pt-8 lg:pb-16">
            {children}
          </main>
        </ToastProvider>
        <SiteFooter locale={lang} t={t} />
        <Suspense fallback={<BottomNavLinks items={items} label={t.nav.label} unreadLabel={t.nav.unread} />}>
          <BottomNav items={items} label={t.nav.label} unreadLabel={t.nav.unread} />
        </Suspense>
      </body>
    </html>
  );
}
