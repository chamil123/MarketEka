import { revalidateTag } from "next/cache";
import { forgetAdStatus } from "@/lib/ads/status";
import { adCacheTag } from "@/lib/api/ads";
import { sellerCacheTag } from "@/lib/api/sellers";
import { parseHook, verifyHook } from "@/lib/edge/hook";

/**
 * The API says ads changed (K-3-18): this server forgets their data and their page's status, so
 * the next request draws them afresh. The API then asks the edge to drop the pages, once every
 * server has forgotten them. Off (404) until WEBSITE_HOOK_SECRET is set; a call that is not
 * signed with it is refused (401).
 */
export async function POST(request: Request): Promise<Response> {
  const secret = process.env.WEBSITE_HOOK_SECRET;
  if (!secret) return new Response(null, { status: 404 });

  const body = await request.text();
  const now = Math.floor(Date.now() / 1000);
  if (!verifyHook(body, request.headers.get("x-marketeka-timestamp"), request.headers.get("x-marketeka-signature"), secret, now)) {
    return new Response(null, { status: 401 });
  }
  const hook = parseHook(body);
  if (!hook) return new Response(null, { status: 400 });

  for (const ad of hook.ads) {
    // The next request waits for fresh data rather than seeing the old ad once more.
    revalidateTag(adCacheTag(ad.id), { expire: 0 });
    forgetAdStatus(ad.id);
  }
  // Their sellers' profiles list them (K-2-13).
  for (const seller of hook.sellers) revalidateTag(sellerCacheTag(seller), { expire: 0 });

  return new Response(null, { status: 204 });
}
