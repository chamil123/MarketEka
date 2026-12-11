import type { Metadata } from "next";
import { KeptPages, RetryButton } from "@/components/pwa/KeptPages";
import { Icon } from "@/components/ui/Icon";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";

export async function generateMetadata({ params }: PageProps<"/[lang]/offline">): Promise<Metadata> {
  return pageMetadata(params, "/offline", (lang) => getDictionary(lang).pwa.offlineTitle, { robots: { index: false, follow: false } });
}

/**
 * The offline page (K-4-23): what the service worker shows for a page it cannot fetch and has not
 * kept. Kept on the device when the service worker installs, with its styles and scripts. Lists
 * the ad pages kept on the device, to read again without a connection. Not indexed.
 */
export default async function OfflinePage({ params }: PageProps<"/[lang]/offline">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <div className="flex items-center gap-3">
        <Icon name="alert" className="size-8 shrink-0 text-warning" />
        <h1 className="text-2xl font-bold">{t.pwa.offlineTitle}</h1>
      </div>
      <p>{t.pwa.offlineIntro}</p>
      <RetryButton label={t.pwa.retry} />
      <KeptPages locale={lang} brand={t.brand} heading={t.pwa.kept} none={t.pwa.keptNone} />
    </section>
  );
}
