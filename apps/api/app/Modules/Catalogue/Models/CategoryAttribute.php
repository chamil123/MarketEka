<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one category uses one attribute: required for which ad types, filter, card, options offered.
 *
 * @property int $id
 * @property int $category_id
 * @property int $attribute_id
 * @property bool $is_required
 * @property list<string> $required_for_types
 * @property array<string, list<string>>|null $required_unless
 * @property bool $is_filterable
 * @property bool $is_sortable
 * @property bool $show_on_card
 * @property list<string>|null $options_subset
 * @property array<string, int|float|string>|null $validation
 * @property array<string, list<string>>|null $visible_when
 * @property string $group
 * @property int $position
 * @property bool $inherited
 * @property string $status
 */
final class CategoryAttribute extends Model
{
    protected $table = 'category_attributes';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'required_for_types' => 'array',
            'required_unless' => 'array',
            'is_filterable' => 'boolean',
            'is_sortable' => 'boolean',
            'show_on_card' => 'boolean',
            'options_subset' => 'array',
            'validation' => 'array',
            'visible_when' => 'array',
            'position' => 'integer',
            'inherited' => 'boolean',
        ];
    }

    /** @return BelongsTo<Attribute, $this> */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
