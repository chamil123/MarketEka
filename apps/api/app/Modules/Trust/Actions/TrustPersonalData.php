<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\Report;
use App\Modules\Trust\Models\Review;
use App\Modules\Trust\Models\Sanction;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;

/**
 * What a member reported, their appeals, the warnings, blocks and suspensions on their account
 * (K-4-18; 11 §10), and their reviews (K-5-09).
 *
 * The copy gives what the member was told or wrote; staff's internal notes and names stay out, and
 * so do reports others made about them, which would expose who reported (K-4-07) [A].
 * Reports, decisions and sanctions are the evidence of how the rules were
 * applied and are kept their own periods (3 years; sanctions 5), linked to the anonymised account
 * (11 §10, §11).
 */
final readonly class TrustPersonalData implements PersonalData
{
    public function __construct(private AdCards $cards) {}

    public function name(): string
    {
        return 'trust';
    }

    public function export(int $memberId): array
    {
        $appeals = Appeal::query()->where('user_id', $memberId)->orderBy('id')->get();
        $wrote = Review::query()->where('reviewer_id', $memberId)->orderBy('id')->get();
        $about = Review::query()->where('seller_id', $memberId)->orderBy('id')->get();
        $listingIds = [...$appeals->pluck('listing_id')->all(), ...$wrote->pluck('listing_id')->all(), ...$about->pluck('listing_id')->all()];
        $cards = $this->cards->ofListings(array_values(array_unique(array_map('intval', $listingIds))), Locale::English);
        $review = static fn (Review $review): array => [
            'ad' => ($cards[$review->listing_id] ?? null)?->publicId,
            'rating' => $review->rating,
            'tags' => $review->tags ?? [],
            'words' => $review->body,
            'status' => $review->status,
            'at' => $review->created_at?->toIso8601ZuluString(),
        ];

        return array_filter([
            'reports_you_made' => Report::query()->where('reporter_id', $memberId)->orderBy('id')->get()->map(static fn (Report $report): array => [
                'reference' => $report->public_id,
                'about' => $report->target_type,
                'reason' => $report->reason,
                'details' => $report->details,
                'status' => $report->status,
                'at' => $report->created_at->toIso8601ZuluString(),
            ])->all(),
            'appeals' => $appeals->map(static fn (Appeal $appeal): array => [
                'ad' => ($cards[$appeal->listing_id] ?? null)?->publicId,
                'text' => $appeal->text,
                'status' => $appeal->status->value,
                'at' => $appeal->created_at->toIso8601ZuluString(),
                'decided_at' => $appeal->decided_at?->toIso8601ZuluString(),
            ])->all(),
            'account_measures' => Sanction::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (Sanction $sanction): array => [
                'kind' => $sanction->type->value,
                'rule' => $sanction->rule_code,
                'from' => $sanction->starts_at->toIso8601ZuluString(),
                'until' => $sanction->ends_at?->toIso8601ZuluString(),
                'lifted_at' => $sanction->lifted_at?->toIso8601ZuluString(),
            ])->all(),
            // Reviews (K-5-09): those the member wrote, and those of their ads, with their answers.
            // The reviewers of their ads stay unnamed [A].
            'reviews_you_wrote' => $wrote->map($review)->all(),
            'reviews_of_your_ads' => $about->map(static fn (Review $one): array => [...$review($one), 'your_answer' => $one->seller_reply])->all(),
        ], static fn (array $rows): bool => $rows !== []);
    }

    public function close(int $memberId): void
    {
        // Nothing: the record of decisions stays as it is.
    }

    /**
     * Reviews (K-5-09, 11 §8): those about the member's ads are deleted with them; those the member
     * wrote stay, without a name (the reviewer is forgotten).
     */
    public function erase(int $memberId): int
    {
        $about = Review::query()->where('seller_id', $memberId)->delete();
        $written = Review::query()->where('reviewer_id', $memberId)->update(['reviewer_id' => null]);

        return (int) $about + (int) $written;
    }
}
