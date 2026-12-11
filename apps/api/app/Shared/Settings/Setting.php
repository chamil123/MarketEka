<?php

declare(strict_types=1);

namespace App\Shared\Settings;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A setting changed from its default (config/settings.php). Read through Settings.
 *
 * @property int $id
 * @property string $key
 * @property mixed $value
 * @property int|null $updated_by
 * @property CarbonImmutable|null $updated_at
 */
final class Setting extends Model
{
    protected $table = 'settings';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json:unicode', 'updated_by' => 'integer', 'updated_at' => 'immutable_datetime'];
    }
}
