<?php

declare(strict_types=1);

namespace App\Shared\Features;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A flag switched away from its default (config/features.php). Read through Features.
 *
 * @property int $id
 * @property string $key
 * @property bool $enabled
 * @property int|null $updated_by
 * @property CarbonImmutable|null $updated_at
 */
final class FeatureFlag extends Model
{
    protected $table = 'feature_flags';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'updated_by' => 'integer', 'updated_at' => 'immutable_datetime'];
    }
}
