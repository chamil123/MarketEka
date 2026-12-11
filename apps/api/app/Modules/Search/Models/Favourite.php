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
        return ['user_id' => 'integer', 'listing_id' => 'integer', 'price_at_save_minor' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
