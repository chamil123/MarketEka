<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One drawing of the category icon set (data/catalogue src/icons). Read by other modules through
 * Catalogue\Contracts\CategoryIcons.
 *
 * @property int $id
 * @property string $key
 * @property string $label_en
 * @property string $label_si
 * @property string $label_ta
 * @property string $view_box
 * @property list<array<string, string>> $shapes
 * @property int $position
 * @property string $status active or retired
 */
final class CategoryIcon extends Model
{
    protected $table = 'category_icons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['shapes' => 'array', 'position' => 'integer'];
    }
}
