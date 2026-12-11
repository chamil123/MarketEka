<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Listings\Contracts\AdPlacement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A boost on an ad (K-6-01, K-6-06): what was sold and when it runs. Listings shows it (the
 * ad's placement columns); this is the record, and what the Top and Featured slots are counted
 * from. A bump happens at once: its row starts and ends at the same moment.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $product_id
 * @property AdPlacement $placement
 * @property int $order_item_id
 * @property int $category_id
 * @property int|null $district_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $status scheduled, active, waiting, ended, cancelled, refunded
 * @property CarbonImmutable|null $waiting_since when it began waiting for its ad to be live again (K-6-08)
 * @property int|null $remaining_minutes the boost's time left while it waits
 * @property int $extended_minutes time added after outages (K-6-08)
 * @property int $impressions
 * @property int $clicks
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ListingPromotion extends Model
{
    public const string SCHEDULED = 'scheduled';

    public const string ACTIVE = 'active';

    /** Its ad is off the site: the time left waits until the ad is live again (K-6-08). */
    public const string WAITING = 'waiting';

    public const string ENDED = 'ended';

    public const string CANCELLED = 'cancelled';

    /** It could not run as sold, and what was paid for it was given back (K-6-08). */
    public const string REFUNDED = 'refunded';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'product_id' => 'integer',
            'placement' => AdPlacement::class,
            'order_item_id' => 'integer',
            'category_id' => 'integer',
            'district_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'waiting_since' => 'immutable_datetime',
            'remaining_minutes' => 'integer',
            'extended_minutes' => 'integer',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
