<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An ad's figures for one day in the market's time (K-4-16, 11 §5): views, numbers shown,
 * WhatsApp opened, conversations started, and saves less removals. Kept 24 months (11 §13; the
 * retention job, K-4-19).
 *
 * @property int $listing_id
 * @property string $date
 * @property int $views
 * @property int $reveals
 * @property int $whatsapp_clicks
 * @property int $chats
 * @property int $favourites
 */
final class ListingDailyStat extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'listing_daily_stats';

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
