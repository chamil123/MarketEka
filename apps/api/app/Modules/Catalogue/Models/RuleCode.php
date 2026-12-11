<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A published posting rule (K-2-18, data/policy). Read by other modules through
 * Catalogue\Contracts\RuleCodes.
 *
 * @property int $id
 * @property string $code
 * @property string $group
 * @property string $group_en
 * @property string $group_si
 * @property string $group_ta
 * @property string $decision
 * @property string $severity
 * @property string $title_en
 * @property string $title_si
 * @property string $title_ta
 * @property string $explanation_en
 * @property string $explanation_si
 * @property string $explanation_ta
 * @property string|null $fix_hint_en
 * @property string|null $fix_hint_si
 * @property string|null $fix_hint_ta
 * @property list<string> $applies_to
 * @property string $detect
 * @property bool $appealable
 * @property string|null $basis
 * @property int $position
 * @property string $status
 */
final class RuleCode extends Model
{
    protected $table = 'rule_codes';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applies_to' => 'array',
            'appealable' => 'boolean',
            'position' => 'integer',
        ];
    }
}
