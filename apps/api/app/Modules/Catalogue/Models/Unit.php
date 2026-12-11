<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A unit of measure with its label in three languages (km, perches).
 *
 * @property int $id
 * @property string $key
 * @property string $label_en
 * @property string $label_si
 * @property string $label_ta
 * @property string $dimension
 * @property int $factor_to_base
 */
final class Unit extends Model
{
    protected $table = 'units';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'factor_to_base' => 'integer',
        ];
    }
}
