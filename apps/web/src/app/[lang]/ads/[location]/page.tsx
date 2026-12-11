import type { Metadata } from "next";
import { searchMetadata, SearchPage } from "@/components/search/SearchPage";

export async function generateMetadata({ params, searchParams }: PageProps<"/[lang]/ads/[location]">): Promise<Metadata> {
  return searchMetadata(params, searchParams);
}

/**
 * Ads in a place (K-3-07, 09 §3): /{lang}/ads/{location}, where the location is a province,
 * district or town ("western-province", "colombo", "nugegoda"). A place the API does not know is
 * not found. The place is known only at request time, so the page streams inside Suspense.
 */
export default function PlacePage({ params, searchParams }: PageProps<"/[lang]/ads/[location]">) {
  return <SearchPage params={params} searchParams={searchParams} />;
}
