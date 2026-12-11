<?php

declare(strict_types=1);

namespace App\Modules\Search\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An ad whose change waits for the search index (K-3-02).
 *
 * @property int $listing_id
 * @property string $token
 * @property CarbonImmutable $changed_at
 */
final class QueuedChange extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'search_index_queue';

    protected $primaryKey = 'listing_id';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'changed_at' => 'immutable_datetime',
        ];
    }
}
