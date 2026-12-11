import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";

/** What pages need from GET /api/v1/meta: the site notice and the public switches (K-1-23), and the contact address (K-4-21). */
export type SiteMeta = {
  notice: string | null;
  features: Record<string, boolean>;
  /** Where to write with questions the report buttons do not cover; null until the owner sets one. */
  contactEmail: string | null;
};

const UNREACHABLE: SiteMeta = { notice: null, features: {}, contactEmail: null };

/**
 * The site notice and switches, in one language. They are the same for every visitor, so they are
 * cached and drawn into the static page shell; a change in the back office shows within about a
 * minute ('minutes': revalidated after 1 minute). Typed end to end from openapi.json: if the API
 * changes this response, `npm run typecheck` fails here.
 *
 * If the API cannot be reached (a build without the API running), pages render without a notice
 * instead of failing.
 */
export async function getSiteMeta(locale: Locale): Promise<SiteMeta> {
  "use cache";
  cacheLife("minutes");

  try {
    const { data, response } = await publicApi(locale).GET("/meta", { signal: AbortSignal.timeout(3000) });
    if (data) return { notice: data.data.notice, features: data.data.features, contactEmail: data.data.contact_email };
    console.warn(`[meta] The API answered ${response.status}; pages render without the site notice.`);
  } catch (error) {
    console.warn("[meta] The API could not be reached; pages render without the site notice.", error);
  }
  return UNREACHABLE;
}
