<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Business\Contracts\TeamRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An invitation to a business's team (K-5-02), by phone number: answered by whoever signs in with
 * that number verified, until it expires. The number is kept only as a keyed hash and masked.
 *
 * @property int $id
 * @property string $public_id
 * @property int $business_id
 * @property string $phone_hash
 * @property string $phone_masked 077 ••• 4567
 * @property TeamRole $role manager or agent
 * @property int $invited_by
 * @property string $status pending, accepted, declined or cancelled
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $responded_at
 * @property int|null $user_id the member who answered
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Business $business
 */
final class BusinessInvitation extends Model
{
    public const string PENDING = 'pending';

    public const string ACCEPTED = 'accepted';

    public const string DECLINED = 'declined';

    public const string CANCELLED = 'cancelled';

    protected $table = 'business_invitations';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $invitation): void {
            $invitation->public_id ??= (string) Str::ulid();
        });
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** Still waiting for an answer, and not expired. */
    public function isOpen(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->isFuture();
    }

    /**
     * Waiting for an answer, and not expired.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function open(Builder $query): Builder
    {
        return $query->where('status', self::PENDING)->where('expires_at', '>', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_id' => 'integer', 'invited_by' => 'integer', 'user_id' => 'integer',
            'role' => TeamRole::class,
            'expires_at' => 'immutable_datetime', 'responded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
