<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use App\Modules\Trust\Contracts\AppealStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A seller's appeal of a return or removal (K-2-19): one per decision, decided by a different
 * staff member (11 §8).
 *
 * @property int $id
 * @property int $decision_id
 * @property int $listing_id
 * @property int $user_id
 * @property int $original_staff_id
 * @property string $text
 * @property AppealStatus $status
 * @property int|null $reviewed_by
 * @property string|null $outcome_note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $decided_at
 * @property ModerationDecision $decision
 */
final class Appeal extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'appeals';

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
            'user_id' => 'integer',
            'original_staff_id' => 'integer',
            'status' => AppealStatus::class,
            'reviewed_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
