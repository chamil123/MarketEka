<?php

declare(strict_types=1);

namespace App\Modules\Search\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A member's saved search (K-4-12): a results page's address and its daily alert.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property array<string, string> $address the API's search parameters, page and order left out
 * @property string $address_hash
 * @property string $path the results page on the website, without the language
 * @property string $alerts daily or off
 * @property CarbonImmutable|null $last_notified_at
 * @property CarbonImmutable|null $last_matched_at
 * @property CarbonImmutable|null $last_opened_at when the member last opened it from their list (K-4-19)
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class SavedSearch extends Model
{
    public const string DAILY = 'daily';

    public const string OFF = 'off';

    protected $table = 'saved_searches';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $search): void {
            $search->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'address' => 'array',
            'last_notified_at' => 'immutable_datetime', 'last_matched_at' => 'immutable_datetime', 'last_opened_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
