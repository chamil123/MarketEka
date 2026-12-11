<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Contracts\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A banned account's number, kept as a keyed hash after the account's data was erased (K-4-18),
 * so that it cannot open a new account or be added to one until `until`. Its email address is
 * kept the same way (K-1-12), so it cannot open a new account by email either.
 *
 * @property string $hash
 * @property CarbonImmutable $until
 * @property CarbonImmutable $created_at
 */
final class BlockedNumber extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'hash';

    protected $keyType = 'string';

    protected $guarded = [];

    /** @param  string  $destination  an E.164 number or a lower-cased email address */
    public static function hashOf(string $destination): string
    {
        return hash_hmac('sha256', 'blocked-number|'.$destination, (string) config('app.key'));
    }

    public static function blocks(PhoneNumber|EmailAddress $destination): bool
    {
        $value = $destination instanceof PhoneNumber ? $destination->e164 : $destination->address;

        return self::query()->whereKey(self::hashOf($value))->where('until', '>', now())->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'until' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
