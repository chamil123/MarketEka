<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingState;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Messaging\Contracts\ContactHistory;
use App\Modules\Messaging\Contracts\ContactProof;
use App\Modules\Trust\Events\ReviewPublished;
use App\Modules\Trust\Models\Review;
use App\Shared\Http\ApiException;
use App\Shared\I18n\ContactDetails;
use App\Shared\I18n\Text;
use App\Shared\Teams\TeamAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member's reviews of sellers (K-5-09, TRS-06; BR12), and the seller's answers.
 *
 * - **Who may write** [A]: a member who was in contact with the seller about that ad
 *   (`ContactHistory`: a chat the seller answered, or the number shown while signed in), from
 *   `reviews.wait_hours` after that contact until `reviews.window_days` after it; once per ad;
 *   never about their own ad or someone in their own business team (R04).
 * - **What it holds**: a rating from 1 to 5, up to `tags_max` of the offered words, and optional
 *   words without phone numbers, emails or links (R02, R03; BR11). Stored as written, with its
 *   script.
 * - **Checks** [A]: a review is held for a person, not shown, when its writer joined recently, when
 *   the seller got many reviews in a short time, or when the writer reviewed the same seller
 *   recently (`reviews.checks`). Otherwise it shows at once.
 * - The seller answers a published review once, and may change or remove the answer; the answer
 *   follows the same words rule. Staff never change either (BR6).
 */
final readonly class ReviewDesk
{
    public function __construct(
        private ListingStates $ads,
        private ContactHistory $contacts,
        private Affiliations $teams,
        private Members $members,
        private TeamAccess $access,
    ) {}

    /**
     * Whether the member may review the ad now; the proof of contact when so.
     *
     * @throws ApiException not_found (404), review_own_ad, review_own_team (403), review_exists (409),
     *                      review_no_contact (403), review_too_soon, review_too_late (422)
     */
    public function mayReview(int $memberId, string $adPublicId): ContactProof
    {
        $ad = $this->ads->find($adPublicId) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        return $this->proofFor($memberId, $ad);
    }

    /**
     * Writes the review: published at once, or held for a person when a check finds a reason.
     *
     * @param  list<string>  $tags
     *
     * @throws ApiException as mayReview()
     * @throws ValidationException tags, body
     */
    public function write(int $memberId, string $adPublicId, int $rating, array $tags, ?string $body): Review
    {
        $ad = $this->ads->find($adPublicId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        $words = self::words($body, 'body', (int) config('reviews.body_max'));
        $tags = self::tags($tags);

        return DB::transaction(function () use ($memberId, $ad, $rating, $tags, $words): Review {
            // One review per member and ad, even when two requests race.
            Review::query()->where('listing_id', $ad->listingId)->where('reviewer_id', $memberId)->lockForUpdate()->first();
            $proof = $this->proofFor($memberId, $ad);
            $hold = $this->holdReason($memberId, $ad->sellerId);

            $review = Review::query()->create([
                'listing_id' => $ad->listingId,
                'reviewer_id' => $memberId,
                'seller_id' => $ad->sellerId,
                'business_id' => $this->access->businessFor($ad->sellerId),
                'rating' => $rating,
                'tags' => $tags === [] ? null : $tags,
                'body' => $words,
                'text_script' => $words === null ? null : Text::script($words)->value,
                'status' => $hold === null ? Review::PUBLISHED : Review::HELD,
                'hold_reason' => $hold,
                'evidence_kind' => $proof->kind,
                'evidence_id' => $proof->id,
            ]);
            if ($hold === null) {
                event(new ReviewPublished((int) $review->id, $review->seller_id, $ad->listingId, $ad->publicId, $ad->title, $rating));
            }

            return $review;
        });
    }

    /** Deletes the member's own review (it leaves the site at once). */
    public function delete(int $memberId, string $reviewPublicId): void
    {
        $review = Review::query()->where('public_id', $reviewPublicId)->where('reviewer_id', $memberId)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
        $review->delete();
    }

    /**
     * The seller's answer to a published review of theirs; null or empty removes it.
     *
     * @throws ApiException not_found (404), review_not_published (409)
     * @throws ValidationException reply
     */
    public function reply(int $sellerId, string $reviewPublicId, ?string $reply): Review
    {
        $review = Review::query()->where('public_id', $reviewPublicId)->where('seller_id', $sellerId)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($review->status !== Review::PUBLISHED) {
            throw new ApiException('review_not_published', 'trust::reviews.errors.not_published', 409);
        }
        $words = self::words($reply, 'reply', (int) config('reviews.reply_max'));
        $review->update([
            'seller_reply' => $words,
            'reply_script' => $words === null ? null : Text::script($words)->value,
            'replied_at' => $words === null ? null : now(),
        ]);

        return $review;
    }

    /**
     * A member reports a published review: it goes to the staff's queue (`reported_at`). The same
     * member's report of the same review counts once [A].
     */
    public function report(int $memberId, string $reviewPublicId): void
    {
        $review = Review::query()->where('public_id', $reviewPublicId)->where('status', Review::PUBLISHED)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($review->reviewer_id === $memberId) {
            return;
        }
        if (! Cache::add("review-report:{$review->id}:{$memberId}", true, now()->addDays(90))) {
            return;
        }
        Review::query()->whereKey($review->id)->increment('report_count');
        if ($review->report_count + 1 >= max(1, (int) config('reviews.report_queue'))) {
            Review::query()->whereKey($review->id)->whereNull('reported_at')->update(['reported_at' => now()]);
        }
    }

    /**
     * The ads the member may still review, the latest contact first: contacted between
     * `window_days` and `wait_hours` ago, not yet reviewed, not their own or their team's.
     *
     * @return list<array{proof: ContactProof, ad: ListingState}>
     */
    public function canReview(int $memberId): array
    {
        $now = CarbonImmutable::now();
        $wait = $now->subHours(max(0, (int) config('reviews.wait_hours')));
        $proofs = $this->contacts->contactedSince($memberId, $now->subDays(max(1, (int) config('reviews.window_days'))), max(1, (int) config('reviews.can_review_max')) * 2);
        $reviewed = Review::query()->where('reviewer_id', $memberId)->whereIn('listing_id', array_map(static fn (ContactProof $proof): int => $proof->listingId, $proofs) ?: [0])->pluck('listing_id')->all();

        $open = [];
        foreach ($proofs as $proof) {
            if ($proof->at->greaterThan($wait) || in_array($proof->listingId, $reviewed, true) || $this->sameTeam($memberId, $proof->sellerId) || $proof->sellerId === $memberId) {
                continue;
            }
            $ad = $this->ads->findById($proof->listingId);
            if ($ad !== null) {
                $open[] = ['proof' => $proof, 'ad' => $ad];
            }
            if (count($open) >= max(1, (int) config('reviews.can_review_max'))) {
                break;
            }
        }

        return $open;
    }

    private function proofFor(int $memberId, ListingState $ad): ContactProof
    {
        if ($ad->sellerId === $memberId) {
            throw new ApiException('review_own_ad', 'trust::reviews.errors.own_ad', 403);
        }
        if ($this->sameTeam($memberId, $ad->sellerId)) {
            throw new ApiException('review_own_team', 'trust::reviews.errors.own_team', 403);
        }
        if (Review::query()->where('listing_id', $ad->listingId)->where('reviewer_id', $memberId)->exists()) {
            throw new ApiException('review_exists', 'trust::reviews.errors.exists', 409);
        }
        $proof = $this->contacts->proofOf($memberId, $ad->listingId);
        if ($proof === null || $proof->sellerId !== $ad->sellerId) {
            throw new ApiException('review_no_contact', 'trust::reviews.errors.no_contact', 403);
        }
        $hours = max(0, (int) config('reviews.wait_hours'));
        if ($proof->at->greaterThan(CarbonImmutable::now()->subHours($hours))) {
            throw new ApiException('review_too_soon', 'trust::reviews.errors.too_soon', 422, params: ['hours' => $hours]);
        }
        $days = max(1, (int) config('reviews.window_days'));
        if ($proof->at->lessThan(CarbonImmutable::now()->subDays($days))) {
            throw new ApiException('review_too_late', 'trust::reviews.errors.too_late', 422, params: ['days' => $days]);
        }

        return $proof;
    }

    /** Both in the same business's team, or one owns the business the other works for (R04). */
    private function sameTeam(int $memberId, int $sellerId): bool
    {
        $mine = $this->teams->ownerOf($memberId);
        $theirs = $this->teams->ownerOf($sellerId);

        return $mine === $sellerId || $theirs === $memberId || ($mine !== null && $mine === $theirs);
    }

    /** The check that holds the review for a person, by its code; null: none. */
    private function holdReason(int $memberId, int $sellerId): ?string
    {
        $checks = (array) config('reviews.checks');
        $member = $this->members->find($memberId);
        if ($member !== null && $member->joinedWithin(max(0, (int) ($checks['new_account_days'] ?? 7)))) {
            return 'new_account';
        }
        $burst = Review::query()->where('seller_id', $sellerId)->where('created_at', '>=', now()->subHours(max(1, (int) ($checks['burst_hours'] ?? 24))))->count();
        if ($burst >= max(1, (int) ($checks['burst_count'] ?? 5))) {
            return 'burst';
        }
        if (Review::query()->where('seller_id', $sellerId)->where('reviewer_id', $memberId)->where('created_at', '>=', now()->subDays(max(1, (int) ($checks['same_seller_days'] ?? 30))))->exists()) {
            return 'same_seller';
        }

        return null;
    }

    /**
     * Words as written, tidied; null when empty. Refused with phone numbers, emails or links.
     *
     * @throws ValidationException
     */
    private static function words(?string $text, string $field, int $max): ?string
    {
        $words = Text::normalize((string) $text);
        if ($words === '') {
            return null;
        }
        if (Text::length($words) > $max) {
            throw ValidationException::withMessages([$field => trans('validation.max.string', ['attribute' => $field, 'max' => $max])]);
        }
        if (ContactDetails::in($words)) {
            throw ValidationException::withMessages([$field => trans('trust::reviews.errors.contact_details')]);
        }

        return $words;
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     *
     * @throws ValidationException
     */
    private static function tags(array $tags): array
    {
        $offered = array_map('strval', (array) config('reviews.tags'));
        $tags = array_values(array_unique($tags));
        if (array_diff($tags, $offered) !== [] || count($tags) > max(0, (int) config('reviews.tags_max'))) {
            throw ValidationException::withMessages(['tags' => trans('trust::reviews.errors.tag_unknown')]);
        }

        return $tags;
    }
}
