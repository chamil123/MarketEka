<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use App\Modules\Trust\Contracts\SanctionData;
use App\Modules\Trust\Contracts\SanctionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A sanction on a member account (K-2-21, 11 §8). Kept 5 years.
 *
 * @property int $id
 * @property int $user_id
 * @property SanctionType $type
 * @property bool $pauses_ads a block on new ads that also holds the member's ads off the site (5 strikes)
 * @property string|null $rule_code
 * @property string|null $reason
 * @property int|null $staff_id null: automatic
 * @property int|null $decision_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $lifted_at
 * @property int|null $lifted_by
 * @property string|null $lift_reason
 * @property CarbonImmutable $created_at
 */
final class Sanction extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'sanctions';

    protected $guarded = ['id'];

    /**
     * In force now: not lifted and not past its end. Warnings are never in force.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('type', '!=', SanctionType::Warning->value)->whereNull('lifted_at')
            ->where(static fn (Builder $when) => $when->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function toData(): SanctionData
    {
        return new SanctionData($this->id, $this->type, $this->rule_code, $this->reason, $this->staff_id, $this->decision_id, $this->starts_at, $this->ends_at, $this->lifted_at, $this->lifted_by, $this->lift_reason, (bool) $this->pauses_ads);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'type' => SanctionType::class,
            'pauses_ads' => 'boolean',
            'staff_id' => 'integer',
            'decision_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'lifted_at' => 'immutable_datetime',
            'lifted_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
