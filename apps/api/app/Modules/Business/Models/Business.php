<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Business\Contracts\BusinessType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A business on Marketeka (K-5-01; 11 §9).
 *
 * @property int $id
 * @property string $public_id
 * @property int $market_id
 * @property int $owner_user_id
 * @property string $name
 * @property string $slug
 * @property BusinessType $type
 * @property string $registration_no
 * @property int|null $city_id
 * @property string|null $about the shop page's text, as written (K-5-03)
 * @property string|null $about_script
 * @property string|null $logo_key
 * @property array<string, array{opens: string, closes: string}|null>|null $hours
 * @property int|null $whatsapp_phone_id
 * @property string $verification_status none, pending, verified, rejected or revoked
 * @property CarbonImmutable|null $verified_at
 * @property string $status active or closed
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, BusinessBranch> $branches
 */
final class Business extends Model
{
    protected $table = 'businesses';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $business): void {
            $business->public_id ??= (string) Str::ulid();
        });
    }

    /** @return HasMany<BusinessMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(BusinessMember::class);
    }

    /** @return HasMany<BusinessBranch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(BusinessBranch::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer', 'owner_user_id' => 'integer', 'city_id' => 'integer',
            'hours' => 'array', 'whatsapp_phone_id' => 'integer',
            'type' => BusinessType::class,
            'verified_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
