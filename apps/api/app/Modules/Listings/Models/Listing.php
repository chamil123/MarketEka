<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Database\Factories\ListingFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * An ad (11 §5). Its status only changes through ListingStateMachine, which keeps the history.
 * Outside this module an ad is referred to by `public_id`, never the sequential id (12).
 *
 * @property int $id
 * @property string $public_id
 * @property int $market_id
 * @property int $user_id
 * @property int|null $business_id
 * @property int $category_id
 * @property AdType $ad_type
 * @property string $title
 * @property string $description
 * @property string|null $text_script
 * @property string $slug
 * @property int|null $price_minor
 * @property string $currency
 * @property string|null $price_period
 * @property bool $is_negotiable
 * @property string|null $condition
 * @property string $seller_kind
 * @property int|null $province_id
 * @property int|null $district_id
 * @property int|null $city_id
 * @property array<string, mixed> $attribute_values
 * @property array<string, mixed>|null $private_values
 * @property list<int> $contact_phone_ids
 * @property bool $allow_chat
 * @property bool $allow_whatsapp
 * @property ListingStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property int|null $reminded_days the last reminder sent before it ends: 5, then 1 (K-2-15)
 * @property CarbonImmutable|null $sold_at
 * @property int $renewed_count
 * @property int|null $quality_score 0–100: photos, completeness (K-3-08)
 * @property int|null $risk_score 0–100, from the risk rules (K-2-17)
 * @property ReviewQueue|null $review_queue the moderation queue it waits in; null until the risk rules looked at it
 * @property CarbonImmutable|null $held_at off the site while the seller's account is suspended or banned (K-2-21)
 * @property CarbonImmutable|null $bumped_at last bumped, for the "newest" order (K-6-06)
 * @property CarbonImmutable|null $top_until a Top ad until then (K-6-06)
 * @property CarbonImmutable|null $urgent_until labelled Urgent until then (K-6-06)
 * @property CarbonImmutable|null $featured_until Featured until then (K-6-06)
 * @property CarbonImmutable|null $reserved_at held for a buyer since then; null: available (K-5-07)
 * @property bool $auto_renew a business's ad runs again by itself when it ends (K-5-07)
 * @property int $auto_renewals renewals in a row by itself, since it was set on
 * @property string|null $content_hash
 * @property int|null $cover_media_id
 * @property int $media_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Listing extends Model
{
    /** @use HasFactory<ListingFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $listing): void {
            $listing->public_id ??= (string) Str::ulid();
        });

        // Every price an ad had, from when (price-drop alerts, statistics).
        $recordPrice = static function (self $listing): void {
            ListingPriceChange::query()->create(['listing_id' => $listing->id, 'price_minor' => $listing->price_minor, 'changed_at' => now()]);
        };
        self::created($recordPrice);
        self::updated(static function (self $listing) use ($recordPrice): void {
            if ($listing->wasChanged('price_minor')) {
                $recordPrice($listing);
            }
        });
    }

    /** @return HasMany<ListingStatusChange, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(ListingStatusChange::class)->orderBy('id');
    }

    /**
     * The ad's photos, cover first (K-2-03).
     *
     * @return HasMany<ListingMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(ListingMedia::class, 'listing_id')->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<ListingPriceChange, $this> */
    public function priceHistory(): HasMany
    {
        return $this->hasMany(ListingPriceChange::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer',
            'user_id' => 'integer',
            'business_id' => 'integer',
            'category_id' => 'integer',
            'ad_type' => AdType::class,
            'price_minor' => 'integer',
            'is_negotiable' => 'boolean',
            'attribute_values' => 'array',
            'private_values' => 'encrypted:array',
            'contact_phone_ids' => 'array',
            'allow_chat' => 'boolean',
            'allow_whatsapp' => 'boolean',
            'status' => ListingStatus::class,
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'reminded_days' => 'integer',
            'sold_at' => 'immutable_datetime',
            'renewed_count' => 'integer',
            'quality_score' => 'integer',
            'risk_score' => 'integer',
            'review_queue' => ReviewQueue::class,
            'held_at' => 'immutable_datetime',
            'bumped_at' => 'immutable_datetime',
            'top_until' => 'immutable_datetime',
            'urgent_until' => 'immutable_datetime',
            'reserved_at' => 'immutable_datetime',
            'auto_renew' => 'boolean',
            'auto_renewals' => 'integer',
            'featured_until' => 'immutable_datetime',
            'cover_media_id' => 'integer',
            'media_count' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
