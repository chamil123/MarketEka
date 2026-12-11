<?php

declare(strict_types=1);

namespace App\Modules\Listings\Database\Factories;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Ads for tests. The category comes from the catalogue (seeded once per test run), by its web
 * address; pass the seller with ->state(['user_id' => $member->id]).
 *
 * @extends Factory<Listing>
 */
class ListingFactory extends Factory
{
    protected $model = Listing::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'market_id' => app(Markets::class)->default()->id,
            'user_id' => 1,
            'category_id' => fn (): int => app(Categories::class)->posting('cars')->categoryId ?? 1,
            'ad_type' => AdType::Sell,
            'title' => 'Toyota Axio 2017',
            'description' => 'One owner, full service record.',
            'text_script' => 'latn',
            'slug' => 'toyota-axio-2017',
            'price_minor' => 485_000_000,
            'currency' => 'LKR',
            'seller_kind' => 'private',
            'attribute_values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'axio', 'year_made' => 2017],
            'contact_phone_ids' => [],
            'status' => ListingStatus::Draft,
        ];
    }

    /** An ad in another category, by its web address ("houses-rent"). */
    public function in(string $categorySlug): static
    {
        return $this->state(fn (): array => ['category_id' => app(Categories::class)->posting($categorySlug)->categoryId ?? 1]);
    }

    public function status(ListingStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
