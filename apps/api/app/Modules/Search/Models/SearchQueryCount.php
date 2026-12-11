<?php

declare(strict_types=1);

namespace App\Modules\Search\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One day's count of one search's words (K-3-09). See the migration for what is never stored.
 *
 * @property int $id
 * @property int $market_id
 * @property CarbonImmutable $day
 * @property string $query_key
 * @property string $text
 * @property string $script
 * @property int $searches
 * @property int $found
 * @property int $found_by different searchers that day whose search found ads
 */
final class SearchQueryCount extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'searches' => 'integer', 'found' => 'integer', 'found_by' => 'integer', 'market_id' => 'integer'];
    }
}
