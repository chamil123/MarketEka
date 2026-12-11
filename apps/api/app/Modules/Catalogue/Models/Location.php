<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A province, district, town or area (06 §3). `path` is the chain of ids, e.g. /1/12/345/.
 *
 * @property int $id
 * @property int $market_id
 * @property int|null $parent_id
 * @property string $level
 * @property string $slug
 * @property string $name_en
 * @property string $name_si
 * @property string $name_ta
 * @property list<string> $aliases
 * @property string|null $lat
 * @property string|null $lng
 * @property string|null $postcode
 * @property string $path
 * @property int $live_listing_count
 * @property string $status
 */
final class Location extends Model
{
    protected $table = 'locations';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Unescaped, so Sinhala and Tamil aliases stay readable and searchable in the column.
            'aliases' => 'json:unicode',
            'live_listing_count' => 'integer',
            // Compared as fixed-point text, so re-saving the same coordinates changes nothing.
            'lat' => 'decimal:6',
            'lng' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
