<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Database\Factories\UserFactory;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\HasApiTokens;

/**
 * A member (11 §3). Signs in by a one-time code to a verified phone (K-1-11); Google and email
 * arrive with K-1-12. Members have no password. Outside this module a member is referred to by
 * id, and to the outside world by `public_id`, never the sequential id (12).
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $market_id
 * @property string|null $display_name
 * @property string|null $display_name_script
 * @property string|null $email
 * @property CarbonImmutable|null $email_verified_at
 * @property int|null $primary_phone_id
 * @property Locale $locale
 * @property MemberKind $kind
 * @property int|null $business_id the business they work for as a manager or an agent (K-5-02)
 * @property MemberStatus $status
 * @property CarbonImmutable|null $posting_blocked_until no new ads until then (K-2-21)
 * @property int $trust_level
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $created_at
 */
class User extends Authenticatable
{
    /**
     * The token in use is a PersonalAccessToken for apps, or a TransientToken for website (cookie) sessions.
     *
     * @use HasApiTokens<HasAbilities>
     */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;
    use SoftDeletes;

    protected $guarded = ['id'];

    /** No "remember me" token: sessions follow the session's own lifetime. */
    protected $rememberTokenName = '';

    protected static function booted(): void
    {
        self::creating(static function (self $user): void {
            $user->public_id ??= (string) Str::ulid();
        });
    }

    /** @return HasMany<UserPhone, $this> */
    public function phones(): HasMany
    {
        return $this->hasMany(UserPhone::class);
    }

    /** @return BelongsTo<UserPhone, $this> */
    public function primaryPhone(): BelongsTo
    {
        return $this->belongsTo(UserPhone::class, 'primary_phone_id');
    }

    /** @return HasOne<UserProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /** @return HasMany<UserIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    public function phoneNumber(): ?PhoneNumber
    {
        $e164 = $this->primaryPhone?->e164;

        return $e164 === null ? null : PhoneNumber::parse($e164);
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'locale' => Locale::class,
            'kind' => MemberKind::class,
            'status' => MemberStatus::class,
            'posting_blocked_until' => 'immutable_datetime',
            'trust_level' => 'integer',
            'business_id' => 'integer',
        ];
    }
}
