<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use App\Modules\Trust\Contracts\Outcome;
use App\Shared\Audit\AppendOnlyBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One review decision (K-2-19, 11 §8): approve, return or remove, by a staff member or by the risk
 * rules, with the queue the ad waited in, how long it waited, and what the rules had found.
 * Append-only: an appeal or a second look adds its own record, never changes this one.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $seller_id
 * @property string|null $queue
 * @property Outcome $decision
 * @property string|null $rule_code
 * @property string|null $note_to_seller
 * @property string|null $internal_note
 * @property int|null $staff_id null: the risk rules
 * @property list<array{rule: string, rule_code: string|null}> $risk_signals
 * @property int|null $seconds_in_queue
 * @property CarbonImmutable $created_at
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class ModerationDecision extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'moderation_decisions';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new LogicException('Moderation decisions are append-only.');
        };

        self::updating($refuse);
        self::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'seller_id' => 'integer',
            'decision' => Outcome::class,
            'staff_id' => 'integer',
            'risk_signals' => 'array',
            'seconds_in_queue' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
