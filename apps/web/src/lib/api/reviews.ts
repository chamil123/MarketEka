import { cacheLife } from "next/cache";
import { isApiError } from "./errors";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { operations } from "./schema";
import { serverApi } from "./server";

type Ok<K extends keyof operations> = operations[K] extends { responses: { 200: { content: { "application/json": infer B } } } } ? B : never;

/** A seller's published reviews page (GET /sellers/{id}/reviews, K-5-09). */
export type SellerReviewsPage = Ok<"v1.trust.reviews.seller">;
export type SellerReview = SellerReviewsPage["data"][number];
/** How many reviews and their average, on a seller, an ad's seller or a shop; null while reviews are off. */
export type Rating = SellerReviewsPage["meta"]["summary"];

/** The member's own reviews and the ads they may still review (GET /me/reviews). */
export type MyReviews = Ok<"v1.trust.reviews.index">["data"];
export type MyReview = MyReviews["written"][number];
export type CanReview = MyReviews["can_review"][number];
/** Reviews of the member's own ads (GET /me/reviews/received). */
export type ReceivedReviews = Ok<"v1.trust.reviews.received">;
/** What the review form offers for one ad (GET /me/reviews/check). */
export type ReviewForm = Ok<"v1.trust.reviews.check">["data"];

export type SellerReviewsAnswer = { status: "ok"; page: SellerReviewsPage } | { status: "off" } | { status: "unavailable" };

/**
 * A seller's published reviews, a page at a time, the latest first, with the summary. The same for
 * everyone, so cached for minutes; "off" while reviews are switched off (503 feature_off).
 */
export async function getSellerReviews(locale: Locale, id: string, page: number): Promise<SellerReviewsAnswer> {
  "use cache";

  let answer: SellerReviewsAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/sellers/{id}/reviews", { params: { path: { id }, query: { page } }, signal: AbortSignal.timeout(3000) });
    if (data) answer = { status: "ok", page: data };
    else if (response.status === 503 || response.status === 404) answer = { status: "off" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable") cacheLife("seconds");
  else cacheLife("minutes");

  return answer;
}

export type MyReviewsAnswer =
  | { status: "ok"; mine: MyReviews; received: ReceivedReviews }
  | { status: "guest" }
  | { status: "off" }
  | { status: "unavailable" };

/**
 * The signed-in member's reviews: written, still to write, and those of their ads (`page` of the
 * received ones). Reads cookies: call inside <Suspense>.
 */
export async function getMyReviews(locale: Locale, page: number): Promise<MyReviewsAnswer> {
  const api = await serverApi(locale);

  try {
    const [mine, received] = await Promise.all([
      api.GET("/me/reviews", { signal: AbortSignal.timeout(5000) }),
      api.GET("/me/reviews/received", { params: { query: { page } }, signal: AbortSignal.timeout(5000) }),
    ]);
    if (mine.response.status === 401) return { status: "guest" };
    if (mine.response.status === 503) return { status: "off" };
    if (!mine.data || !received.data) return { status: "unavailable" };

    return { status: "ok", mine: mine.data.data, received: received.data };
  } catch {
    return { status: "unavailable" };
  }
}

export type ReviewFormAnswer =
  | { status: "ok"; form: ReviewForm }
  | { status: "refused"; message: string }
  | { status: "guest" }
  | { status: "off" }
  | { status: "unavailable" };

/**
 * Whether the member may review the ad now, and what the form offers; refused with the API's
 * reason, in the request's language. Reads cookies: call inside <Suspense>.
 */
export async function getReviewForm(locale: Locale, ad: string): Promise<ReviewFormAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/reviews/check", { params: { query: { ad } }, signal: AbortSignal.timeout(5000) });
    if (data) return { status: "ok", form: data.data };
    if (response.status === 401) return { status: "guest" };
    if (response.status === 503) return { status: "off" };
    if (isApiError(error) && [403, 404, 409, 422].includes(response.status)) return { status: "refused", message: error.error.message };

    return { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}
