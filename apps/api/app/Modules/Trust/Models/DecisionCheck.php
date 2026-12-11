<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use App\Modules\Trust\Contracts\CheckKind;
use App\Modules\Trust\Contracts\CheckStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A second look at a decision (K-2-19): a removal under a severe rule, or a sampled approval by the
 * risk rules. Checked by someone other than whoever decided.
 *
 * @property int $id
 * @property int $decision_id
 * @property int $listing_id
 * @property CheckKind $kind
 * @property int|null $original_staff_id
 * @property CheckStatus $status
 * @property int|null $checked_by
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $checked_at
 * @property ModerationDecision $decision
 */
final class DecisionCheck extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'decision_checks';

    protected $guarded = ['id'];

    /** @return BelongsTo<ModerationDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(ModerationDecision::class, 'decision_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decision_id' => 'integer',
            'listing_id' => 'integer',
            'kind' => CheckKind::class,
            'original_staff_id' => 'integer',
            'status' => CheckStatus::class,
            'checked_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
        ];
    }
}
