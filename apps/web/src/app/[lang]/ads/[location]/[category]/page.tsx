import type { Metadata } from "next";
import { searchMetadata, SearchPage } from "@/components/search/SearchPage";

export async function generateMetadata({ params, searchParams }: PageProps<"/[lang]/ads/[location]/[category]">): Promise<Metadata> {
  return searchMetadata(params, searchParams);
}

/**
 * A category in a place (K-3-07, 09 §3): /{lang}/ads/{location}/{category}, "Cars in Kandy", or
 * in all of Sri Lanka with /sri-lanka/ (K-3-14). Its filters are in the query, except a single
 * brand and model, which have their own page (`[...item]`).
 */
export default function PlaceCategoryPage({ params, searchParams }: PageProps<"/[lang]/ads/[location]/[category]">) {
  return <SearchPage params={params} searchParams={searchParams} />;
}
