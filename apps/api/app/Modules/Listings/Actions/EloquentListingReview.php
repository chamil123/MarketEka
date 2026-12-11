<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Listings\Contracts\ListingReview;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\ActorType;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\Eloquent\Builder;

final class EloquentListingReview implements ListingReview
{
    /** Earlier decisions on the seller's other ads shown beside an ad. */
    private const int DECISIONS = 5;

    public function __construct(
        private readonly Categories $categories,
        private readonly Places $places,
        private readonly Members $members,
        private readonly RuleCodes $rules,
        private readonly ValueLabels $labels,
        private readonly PhotoFiles $files,
    ) {}

    public function queue(TableQuery $query, Locale $locale): TableResult
    {
        $ads = self::waitingQuery()->addSelect(['submitted_at' => self::sentAt()]);
        $queue = ReviewQueue::tryFrom((string) $query->filter('queue'));
        if ($queue === ReviewQueue::HighRisk) {
            // Ads the rules have not looked at yet are worked as high risk.
            $ads->where(static fn (Builder $where) => $where->where('review_queue', $queue->value)->orWhereNull('review_queue'));
        } elseif ($queue !== null) {
            $ads->where('review_queue', $queue->value);
        }
        $query->applySearch($ads, ['title']);
        if ($query->sort === null || $query->sort === 'priority') {
            self::inOrderOfWork($ads, $query->direction);
        } else {
            $query->applySort($ads, ['submitted_at' => 'submitted_at', 'price' => 'price_minor']);
        }

        return $query->paginate($ads, function (Listing $listing) use ($locale): array {
            $rules = $this->categories->postingById($listing->category_id);
            $sent = $listing->getAttribute('submitted_at');

            return [
                'id' => $listing->public_id,
                'title' => $listing->title,
                'category' => implode(' › ', $rules?->pathIn($locale) ?? []),
                'price_minor' => $listing->price_minor,
                'currency' => $listing->currency,
                'photo_count' => $listing->media_count,
                'submitted_at' => $sent === null ? null : (string) $sent,
                'review_mode' => ($rules->reviewMode ?? ReviewMode::AlwaysManual)->value,
                'seller_kind' => $listing->seller_kind,
                'review_queue' => $listing->review_queue?->value,
                'risk_score' => $listing->risk_score,
            ];
        });
    }

    public function waiting(): int
    {
        return self::waitingQuery()->count();
    }

    public function next(?string $exceptPublicId = null): ?string
    {
        $next = self::inOrderOfWork(self::waitingQuery()->addSelect(['submitted_at' => self::sentAt()])
            ->when($exceptPublicId !== null, static fn (Builder $query) => $query->where('public_id', '!=', $exceptPublicId)))
            ->first();

        return $next?->public_id;
    }

    public function review(string $publicId, Locale $locale): ?array
    {
        $listing = Listing::query()->with(['media', 'statusHistory'])->where('public_id', $publicId)->first();
        if ($listing === null) {
            return null;
        }
        $rules = $this->categories->postingById($listing->category_id);
        $city = $listing->city_id === null ? null : $this->places->find($listing->city_id);
        $district = $listing->district_id === null ? null : $this->places->find($listing->district_id);
        $member = $this->members->find($listing->user_id);
        $phones = $member->verifiedPhones ?? [];
        $sent = $listing->statusHistory->filter(static fn (ListingStatusChange $change): bool => $change->to_status === ListingStatus::PendingReview)->last();

        return [
            'id' => $listing->public_id,
            'listing_id' => $listing->id,
            'status' => $listing->status->value,
            'title' => $listing->title,
            'description' => $listing->description,
            'ad_type' => $listing->ad_type->value,
            'category' => array_map('strval', $rules?->pathIn($locale) ?? []),
            'price' => $listing->price_minor === null ? null : ['amount_minor' => $listing->price_minor, 'currency' => $listing->currency],
            'price_period' => $listing->price_period,
            'negotiable' => $listing->is_negotiable,
            'place' => $city === null || $district === null ? null : $city->name($locale).', '.$district->name($locale),
            // What buyers see; private fields (chassis number, IMEI) stay out of the console.
            'facts' => array_map(static fn (array $value): array => ['field' => $value['field'], 'label' => $value['label']], $this->labels->of($listing->category_id, $listing->attribute_values, $locale)),
            'photos' => $listing->media->map(fn (ListingMedia $media): array => ['full' => $this->files->link($media, 'full'), 'thumb' => $this->files->link($media, 'thumb')])->values()->all(),
            'contact' => [
                'phones' => array_values(array_filter(array_map(static fn (int $id): ?string => isset($phones[$id]) ? PhoneNumber::parse($phones[$id])?->national() : null, $listing->contact_phone_ids))),
                'whatsapp' => $listing->allow_whatsapp,
            ],
            'seller' => [
                'id' => $listing->user_id,
                'public_id' => $member->publicId ?? '',
                'name' => $member?->displayName,
                'kind' => $listing->seller_kind,
                'status' => $member?->status->value ?? 'unknown',
                // The language they read Marketeka in: a note to them is best written in it (K-L-04).
                'locale' => $member?->locale->value ?? 'en',
                'since' => $member?->memberSince?->toIso8601ZuluString(),
                'ads' => $this->adsOf($listing->user_id),
                'decisions' => $this->decisionsOf($listing, $locale),
            ],
            'history' => $listing->statusHistory->map(static fn (ListingStatusChange $change): array => [
                'status' => $change->to_status->value,
                'at' => $change->created_at->toIso8601ZuluString(),
                'actor' => $change->actor_type->value,
                'rule_code' => $change->rule_code,
                'note' => $change->note,
            ])->values()->all(),
            'submitted_at' => $sent?->created_at->toIso8601ZuluString(),
            'review_mode' => ($rules->reviewMode ?? ReviewMode::AlwaysManual)->value,
            'review_queue' => $listing->review_queue?->value,
            'risk_score' => $listing->risk_score,
        ];
    }

    /** @return Builder<Listing> */
    private static function waitingQuery(): Builder
    {
        return Listing::query()->select('listings.*')->where('status', ListingStatus::PendingReview->value);
    }

    /**
     * The order of work: queue by queue (ReviewQueue::rank), then the longest waiting first.
     *
     * @param  Builder<Listing>  $ads  selects `submitted_at`
     * @return Builder<Listing>
     */
    private static function inOrderOfWork(Builder $ads, string $direction = 'asc'): Builder
    {
        $when = implode(' ', array_map(static fn (ReviewQueue $queue): string => sprintf("WHEN '%s' THEN %d", $queue->value, ReviewQueue::rank($queue)), ReviewQueue::cases()));
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        return $ads->orderByRaw("CASE review_queue {$when} ELSE ".ReviewQueue::rank(null)." END {$direction}")
            ->orderBy('submitted_at', $direction)->orderBy('id', $direction);
    }

    /**
     * When the ad was last sent for review.
     *
     * @return Builder<ListingStatusChange>
     */
    private static function sentAt(): Builder
    {
        return ListingStatusChange::query()->select('created_at')->whereColumn('listing_id', 'listings.id')
            ->where('to_status', ListingStatus::PendingReview->value)->orderByDesc('id')->limit(1);
    }

    /**
     * The seller's ads by status.
     *
     * @return array<string, int>
     */
    private function adsOf(int $userId): array
    {
        $counts = Listing::query()->where('user_id', $userId)->where('status', '!=', ListingStatus::Draft->value)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        return array_map('intval', $counts);
    }

    /**
     * Staff returns and removals of the seller's other ads, the newest first.
     *
     * @return list<array{at: string, status: string, rule_code: string|null, title: string}>
     */
    private function decisionsOf(Listing $listing, Locale $locale): array
    {
        $others = Listing::query()->where('user_id', $listing->user_id)->where('id', '!=', $listing->id)->pluck('id')->all();

        return ListingStatusChange::query()->whereIn('listing_id', $others)->where('actor_type', ActorType::Staff->value)
            ->whereIn('to_status', [ListingStatus::Returned->value, ListingStatus::Removed->value])
            ->orderByDesc('id')->limit(self::DECISIONS)->get()
            ->map(fn (ListingStatusChange $change): array => [
                'at' => $change->created_at->toIso8601ZuluString(),
                'status' => $change->to_status->value,
                'rule_code' => $change->rule_code,
                'title' => $change->rule_code === null ? '' : ($this->rules->find($change->rule_code)?->title($locale) ?? $change->rule_code),
            ])->values()->all();
    }
}
