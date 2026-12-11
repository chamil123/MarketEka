<?php

declare(strict_types=1);

namespace App\Modules\Search\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved search's digest that was sent (K-4-12; 11 §6): the ads it named, kept 90 days.
 *
 * @property int $id
 * @property int $saved_search_id
 * @property list<string> $listing_ids public ids of the ads named
 * @property int $found how many ads were new
 * @property string $channel notice: the notification centre, and email with it
 * @property CarbonImmutable $sent_at
 */
final class SearchAlertDelivery extends Model
{
    public $timestamps = false;

    protected $table = 'search_alert_deliveries';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['saved_search_id' => 'integer', 'listing_ids' => 'array', 'found' => 'integer', 'sent_at' => 'immutable_datetime'];
    }
}
