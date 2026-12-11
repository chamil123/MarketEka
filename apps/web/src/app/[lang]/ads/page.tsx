import type { Metadata } from "next";
import { searchMetadata, SearchPage } from "@/components/search/SearchPage";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale } from "@/i18n/page";

export async function generateMetadata({ params, searchParams }: PageProps<"/[lang]/ads">): Promise<Metadata> {
  return searchMetadata(params, searchParams);
}

/** All ads, in all of Sri Lanka: /{lang}/ads, with words, an order or a page in the query (K-3-06). A category has its own path (K-3-14). */
export default async function Page({ params, searchParams }: PageProps<"/[lang]/ads">) {
  const lang = await pageLocale(params);
  return <SearchPage params={params} searchParams={searchParams} loading={getDictionary(lang).common.loading} />;
}
