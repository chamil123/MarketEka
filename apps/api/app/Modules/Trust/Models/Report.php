<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A member's report (TRS-01): on a conversation (K-4-07) or an ad (K-4-08). Kept 3 years after it
 * was made (11 §8); an open report is never pruned.
 *
 * @property int $id
 * @property string $public_id
 * @property int $reporter_id
 * @property string $target_type a ReportTarget value
 * @property int $target_id
 * @property string|null $message_ref a conversation's message the report points at (its public id), or null
 * @property int $subject_id the member whose conduct is reported
 * @property string $reason a ReportReason value
 * @property string|null $details the reporter's own words, as written
 * @property string|null $details_script
 * @property string $status open, actioned or dismissed
 * @property int|null $handled_by
 * @property CarbonImmutable|null $handled_at
 * @property string|null $rule_code the rule found broken, when acted on (K-4-08)
 * @property string|null $outcome_note the moderator's internal note, never shown to the members
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Report extends Model
{
    public const string OPEN = 'open';

    protected $table = 'reports';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $report): void {
            $report->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reporter_id' => 'integer', 'target_id' => 'integer', 'subject_id' => 'integer', 'handled_by' => 'integer',
            'handled_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
