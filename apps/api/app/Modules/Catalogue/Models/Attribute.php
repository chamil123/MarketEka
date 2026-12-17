<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable field definition (Brand, Mileage), 07 §2.
 *
 * @property int $id
 * @property string $key
 * @property string $label_en
 * @property string $label_si
 * @property string $label_ta
 * @property string $type
 * @property string $group
 * @property string|null $unit
 * @property list<string> $allowed_units
 * @property array<string, int|float|string> $validation
 * @property int|null $depends_on_attribute_id
 * @property array<string, list<string>>|null $visible_when
 * @property string|null $help_en
 * @property string|null $help_si
 * @property string|null $help_ta
 * @property bool $is_private
 * @property bool $is_fixed
 * @property string|null $vision_prompt the photo reader's sentence, "{}" for the option's name (D29)
 * @property string $status
 */
final class Attribute extends Model
{
    protected $table = 'attributes';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allowed_units' => 'array',
            'validation' => 'array',
            'visible_when' => 'array',
            'is_private' => 'boolean',
            'is_fixed' => 'boolean',
        ];
    }

    /** @return HasMany<AttributeOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(AttributeOption::class)->orderBy('position');
    }

    /** @return BelongsTo<self, $this> */
    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_attribute_id');
    }

    /**
     * The categories' uses of this attribute (their form fields).
     *
     * @return HasMany<CategoryAttribute, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(CategoryAttribute::class);
    }
}
