import type { Metadata } from "next";
import { PriceList } from "@/components/pricing/PriceList";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getPrices, getPricing } from "@/lib/api/pricing";

export async function generateMetadata({ params }: PageProps<"/[lang]/pricing">): Promise<Metadata> {
  return pageMetadata(params, "/pricing", (lang) => getDictionary(lang).pricing.title);
}

/**
 * The price page (K-2-23, PAY-01; 09 §3 `/{lang}/pricing`): public from the start, while
 * everything is free, so no price ever comes as a surprise. The same for everyone; indexed.
 */
export default async function PricingPage({ params }: PageProps<"/[lang]/pricing">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-3xl">
      <PriceList pricing={await getPricing(lang)} prices={await getPrices(lang)} locale={lang} t={t} />
    </section>
  );
}
