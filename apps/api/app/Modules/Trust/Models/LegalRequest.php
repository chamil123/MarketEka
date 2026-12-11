<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use App\Modules\Trust\Contracts\LegalChannel;
use App\Modules\Trust\Contracts\LegalRequestKind;
use App\Modules\Trust\Contracts\LegalRequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A request from the police, a court or another authority (K-4-20, TRS-12). Kept 7 years after it
 * was closed, and never while its hold lasts.
 *
 * @property int $id
 * @property string $public_id
 * @property LegalRequestKind $kind
 * @property string $authority
 * @property string $reference
 * @property LegalChannel $received_via
 * @property CarbonImmutable $received_at
 * @property string $scope as written in the request
 * @property LegalRequestStatus $status
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $hold_until nothing it names is deleted before then
 * @property int $staff_id who entered it
 * @property int|null $handled_by
 * @property CarbonImmutable|null $handled_at
 * @property string|null $response_summary what was given, or why not
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class LegalRequest extends Model
{
    protected $table = 'legal_requests';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $request): void {
            $request->public_id ??= (string) Str::ulid();
        });
    }

    /** @return HasMany<LegalRequestTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(LegalRequestTarget::class, 'legal_request_id');
    }

    /** Whether its hold lasts. */
    public function holding(): bool
    {
        return $this->hold_until !== null && $this->hold_until->isFuture();
    }

    public function overdue(): bool
    {
        return $this->status === LegalRequestStatus::Open && $this->due_at->isPast();
    }

    /**
     * Requests whose hold lasts.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeHolding(Builder $query): Builder
    {
        return $query->where('hold_until', '>', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LegalRequestKind::class,
            'received_via' => LegalChannel::class,
            'status' => LegalRequestStatus::class,
            'staff_id' => 'integer', 'handled_by' => 'integer',
            'received_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'hold_until' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
