<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name_en
 * @property string $name_si
 * @property string $name_ta
 * @property string $currency
 * @property string $timezone
 * @property string $default_locale
 * @property list<string> $locales
 * @property string $status
 */
final class Market extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['locales' => 'array'];
    }
}
