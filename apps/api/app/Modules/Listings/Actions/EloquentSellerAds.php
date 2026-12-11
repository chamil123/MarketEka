<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\SellerAds;
use App\Modules\Listings\Events\SellerAdsHeld;
use App\Modules\Listings\Models\Listing;

final class EloquentSellerAds implements SellerAds
{
    public function hold(int $sellerId, bool $held): int
    {
        $ads = Listing::query()->where('user_id', $sellerId);
        $held ? $ads->whereNull('held_at') : $ads->whereNotNull('held_at');
        $ids = array_map('intval', $ads->pluck('id')->all());
        if ($ids === []) {
            return 0;
        }

        $changed = Listing::query()->whereIn('id', $ids)->update(['held_at' => $held ? now() : null]);
        event(new SellerAdsHeld($sellerId, $held, $ids));

        return $changed;
    }
}
