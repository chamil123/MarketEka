<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A category and its rules (07 §3, §6).
 *
 * @property int $id
 * @property int $market_id
 * @property int|null $parent_id
 * @property string $key
 * @property string $slug
 * @property string $name_en
 * @property string $name_si
 * @property string $name_ta
 * @property string $path
 * @property int $position
 * @property string|null $icon
 * @property list<string> $allowed_ad_types
 * @property string $review_mode
 * @property string $required_verification
 * @property bool $price_required
 * @property int|null $price_min_minor
 * @property int|null $price_max_minor
 * @property int|null $free_active_ads_private
 * @property int $ad_lifetime_days
 * @property int $photo_min
 * @property int $photo_max
 * @property int|null $safety_notice_id
 * @property string $status
 */
final class Category extends Model
{
    protected $table = 'categories';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allowed_ad_types' => 'array',
            'price_required' => 'boolean',
            'price_min_minor' => 'integer',
            'price_max_minor' => 'integer',
            'free_active_ads_private' => 'integer',
            'position' => 'integer',
            'ad_lifetime_days' => 'integer',
            'photo_min' => 'integer',
            'photo_max' => 'integer',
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

    /** @return HasMany<CategoryAttribute, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(CategoryAttribute::class)->orderBy('position');
    }

    /** @return BelongsTo<SafetyNotice, $this> */
    public function safetyNotice(): BelongsTo
    {
        return $this->belongsTo(SafetyNotice::class);
    }
}
