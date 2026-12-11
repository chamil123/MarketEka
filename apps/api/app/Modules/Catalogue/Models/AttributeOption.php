<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A value of a select field; models point at their brand (parent_option_id).
 *
 * @property int $id
 * @property int $attribute_id
 * @property int|null $parent_option_id
 * @property string $value
 * @property string $label_en
 * @property string $label_si
 * @property string $label_ta
 * @property list<string> $aliases
 * @property int $position
 * @property string $status
 */
final class AttributeOption extends Model
{
    protected $table = 'attribute_options';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Unescaped, so Sinhala and Tamil aliases stay readable and searchable in the column.
            'aliases' => 'json:unicode',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<self, $this> */
    public function parentOption(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_option_id');
    }
}
