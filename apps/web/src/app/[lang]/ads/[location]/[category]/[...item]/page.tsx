import type { Metadata } from "next";
import { searchMetadata, SearchPage } from "@/components/search/SearchPage";

export async function generateMetadata({ params, searchParams }: PageProps<"/[lang]/ads/[location]/[category]/[...item]">): Promise<Metadata> {
  return searchMetadata(params, searchParams);
}

/**
 * A category's item in a place (K-3-14, 09 §3): /{lang}/ads/{location}/{category}/{brand} and
 * .../{brand}/{model}, "Toyota Axio in Kandy". Which fields the parts are is the category's form's
 * (the API's `path_fields`); a part that is not one of their choices is not found.
 */
export default function ItemPage({ params, searchParams }: PageProps<"/[lang]/ads/[location]/[category]/[...item]">) {
  return <SearchPage params={params} searchParams={searchParams} />;
}
