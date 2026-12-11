<?php

declare(strict_types=1);

namespace App\Modules\Search\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An ad a member opened lately (K-4-15). Kept for the period `recently_viewed` of config/retention.php (11 §6: 90 days),
 * until the member clears their list, or until their account goes.
 *
 * @property int $user_id
 * @property int $listing_id
 * @property string $listing_public_id
 * @property CarbonImmutable $viewed_at
 */
final class RecentlyViewed extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'recently_viewed';

    protected $primaryKey = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'listing_id' => 'integer', 'viewed_at' => 'immutable_datetime'];
    }
}
