<?php

declare(strict_types=1);

namespace App\Modules\Search\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An ad a member saved (K-4-11). Kept until they remove it or their account goes (11 §6).
 *
 * @property int $user_id
 * @property int $listing_id
 * @property string $listing_public_id
 * @property int|null $price_at_save_minor
 * @property int|null $price_alerted_minor the lowest price the member was told of (K-5-16)
 * @property CarbonImmutable|null $price_alerted_at
 * @property CarbonImmutable|null $created_at
 */
final class Favourite extends Model
{
    public const null UPDATED_AT = null;

    public $incrementing = false;

    protected $table = 'favourites';

    protected $primaryKey = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'listing_id' => 'integer', 'price_at_save_minor' => 'integer', 'price_alerted_minor' => 'integer', 'price_alerted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
