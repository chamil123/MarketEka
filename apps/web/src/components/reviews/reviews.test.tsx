import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import type { MyReviews, ReceivedReviews, ReviewForm as Offer, SellerReview, SellerReviewsPage } from "@/lib/api/reviews";
import { pickTag, ratingLine, reviewStatus, shareOf, starsOf } from "@/lib/reviews";
import { MyReviewsArea } from "./MyReviewsArea";
import { RatingLine } from "./RatingLine";
import { ReviewForm } from "./ReviewForm";
import { SellerReviews } from "./SellerReviews";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const AD = "01M8AD000000000000000000AA";

const review: SellerReview = {
  id: "01M8REVIEW00000000000000AA",
  rating: 4,
  tags: [{ key: "quick_reply", label: "Quick to reply" }],
  body: "කාර් එක හොඳයි",
  text_lang: "si",
  reviewer: { name: "Nimal" },
  ad: { id: AD, title: "Toyota Axio 2017" },
  created_at: "2026-12-10T04:00:00Z",
  reply: { body: "Thank you!", text_lang: "en", at: "2026-12-11T04:00:00Z" },
};
const stars = [5, 4, 3, 2, 1].map((rating) => ({ rating, reviews: rating === 5 ? 1 : rating === 4 ? 2 : 0 }));
const page: SellerReviewsPage = { data: [review, { ...review, id: "01M8REVIEW00000000000000AB", reviewer: { name: null }, ad: null, reply: null, body: null, tags: [] }], meta: { summary: { count: 3, average: 4.3 }, stars, page: 1, last_page: 2, min_shown: 3 } };

describe("reviews (K-5-09)", () => {
  it("draws stars, the rating line, the bars and the tag picker", () => {
    const t = getDictionary("en").reviews;
    expect(starsOf(4)).toBe("★★★★☆");
    expect(starsOf(7)).toBe("★★★★★");
    expect(ratingLine(null, t)).toBeNull();
    expect(ratingLine({ count: 0, average: null }, t)).toBeNull();
    expect(ratingLine({ count: 1, average: null }, t)).toEqual({ average: null, count: "1 review", label: "1 review" });
    expect(ratingLine({ count: 1280, average: 4.25 }, t)).toEqual({ average: "4.3 out of 5", count: "1,280 reviews", label: "Rated 4.3 out of 5 from 1,280 reviews" });
    expect(shareOf(2, 3)).toBe(67);
    expect(shareOf(0, 0)).toBe(0);
    expect(pickTag(["a"], "b", 2)).toEqual(["a", "b"]);
    expect(pickTag(["a", "b"], "c", 2)).toEqual(["a", "b"]);
    expect(pickTag(["a", "b"], "a", 2)).toEqual(["b"]);
    expect(reviewStatus({ status: "hidden", rule: { code: "R02", title: "Abuse" } }, getDictionary("en").reviews.mine)).toBe("Hidden under rule R02: Abuse");
    expect(reviewStatus({ status: "held", rule: null }, getDictionary("en").reviews.mine)).toBe("Waiting for a check by Marketeka staff");
  });

  it("says nothing without reviews, and reads the rating whole to a screen reader", () => {
    const t = getDictionary("en").reviews;
    expect(renderToStaticMarkup(<RatingLine rating={null} t={t} />)).toBe("");
    const markup = renderToStaticMarkup(<RatingLine rating={{ count: 12, average: 4.6 }} t={t} href="/en/seller/x#reviews" />);
    expect(markup).toContain('href="/en/seller/x#reviews"');
    expect(markup).toContain("Rated 4.6 out of 5 from 12 reviews");
    expect(audit(markup)).toEqual([]);
  });

  it("shows a seller's reviews as written, with answers, bars and pages, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<SellerReviews page={page} pageNo={1} here={`/${locale}/seller/x`} locale={locale} t={t} />);
      expect(markup).toContain('id="reviews"');
      expect(markup).toContain('lang="si"');
      expect(markup).toContain("කාර් එක හොඳයි");
      expect(markup).toContain("Thank you!");
      expect(markup).toContain(`href="/${locale}/ad/${AD}"`);
      expect(markup).toContain(fill(t.reviews.starRowLabel, { rating: 4, count: "2" }));
      expect(markup).toContain(t.reviews.unnamed);
      expect(markup).toContain(t.reviews.adGone);
      expect(markup).toContain(`href="/${locale}/seller/x?reviews=2#reviews"`);
      expect(markup).toContain(t.reviews.report);
      expect(audit(markup)).toEqual([]);
    }
  });

  it("gives a member what to review, where their reviews stand, and the reviews of their ads to answer", () => {
    const mine: MyReviews = {
      written: [{ ...review, status: "hidden", rule: { code: "R02", title: "Abuse or personal details" } }],
      can_review: [{ ad: { id: AD, title: "Honda Fit 2014" }, seller: { name: "Kamal" }, contacted_at: "2026-12-01T04:00:00Z", via: "chat" }],
    };
    const received: ReceivedReviews = { data: [{ ...review, reply: null }], meta: { page: 1, last_page: 1, total: 1, reply_max: 600 } };
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<MyReviewsArea mine={mine} received={received} pageNo={1} locale={locale} t={t} />);
      expect(markup).toContain(`href="/${locale}/account/reviews/new?ad=${AD}"`);
      expect(markup).toContain(fill(t.reviews.mine.hidden, { code: "R02", title: "Abuse or personal details" }));
      expect(markup).toContain(t.reviews.mine.answer);
      expect(markup).toContain(t.reviews.mine.delete);
      expect(markup).not.toContain(t.reviews.report);
      expect(audit(markup)).toEqual([]);
    }
  });

  it("offers five stars, the words to tick and the member's own words", () => {
    const offer: Offer = { ad: { id: AD, title: "Toyota Axio 2017" }, seller: { name: "Chathura" }, tags: [{ key: "as_described", label: "As described" }], tags_max: 4, body_max: 1000 };
    const t = getDictionary("ta");
    const markup = renderToStaticMarkup(<ReviewForm locale="ta" ad={AD} offer={offer} back="/ta/account/reviews" t={{ ...t.reviews.form, network: t.errors.network, unknown: t.errors.unknown }} />);
    expect(markup.match(/type="radio"/g)).toHaveLength(5);
    expect(markup).toContain(fill(t.reviews.form.star, { rating: 5 }));
    expect(markup).toContain('aria-pressed="false"');
    expect(markup).toContain('maxLength="1000"');
    expect(audit(markup)).toEqual([]);
  });
});
