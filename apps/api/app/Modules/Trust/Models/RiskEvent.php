<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A risk rule that fired on an ad (K-2-17). Kept 12 months (11 §8).
 *
 * @property int $id
 * @property string $subject_type listing
 * @property int $subject_id
 * @property string $rule a RiskRule value
 * @property string|null $rule_code
 * @property int $score
 * @property array<string, string|int|null> $context
 * @property CarbonImmutable $created_at
 */
final class RiskEvent extends Model
{
    public const string LISTING = 'listing';

    public const UPDATED_AT = null;

    protected $table = 'risk_events';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'score' => 'integer',
            'context' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
