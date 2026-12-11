<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An ad's figures for one month, once its daily rows are older than their period (K-4-19; 11 §5
 * "24 months, then rolled up to monthly"). The seller's totals add these to the daily rows.
 *
 * @property int $listing_id
 * @property string $month the month's first day, in the market's time
 * @property int $views
 * @property int $reveals
 * @property int $whatsapp_clicks
 * @property int $chats
 * @property int $favourites
 */
final class ListingMonthlyStat extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'listing_monthly_stats';

    protected $primaryKey = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['listing_id' => 'integer', 'views' => 'integer', 'reveals' => 'integer', 'whatsapp_clicks' => 'integer', 'chats' => 'integer', 'favourites' => 'integer'];
    }
}
