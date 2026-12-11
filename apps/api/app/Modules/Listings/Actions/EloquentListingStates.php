<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingState;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingStatusChange;

final class EloquentListingStates implements ListingStates
{
    public function find(string $publicId): ?ListingState
    {
        return self::state(Listing::query()->where('public_id', $publicId)->first());
    }

    public function findById(int $listingId): ?ListingState
    {
        return self::state(Listing::query()->whereKey($listingId)->first());
    }

    public function countsOf(int $sellerId): array
    {
        $counts = Listing::query()->where('user_id', $sellerId)->where('status', '!=', ListingStatus::Draft->value)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        return array_map('intval', $counts);
    }

    private static function state(?Listing $listing): ?ListingState
    {
        if ($listing === null) {
            return null;
        }
        $rule = $listing->status->needsRule()
            ? ListingStatusChange::query()->where('listing_id', $listing->id)->where('to_status', $listing->status->value)->orderByDesc('id')->value('rule_code')
            : null;

        return new ListingState($listing->id, $listing->public_id, $listing->user_id, $listing->status, $listing->title, is_string($rule) ? $rule : null, $listing->expires_at);
    }
}
