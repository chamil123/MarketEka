<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AppendOnlyBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One status change of an ad, with who made it and why (11 §5): the seller, staff or the system,
 * and for a return or removal the published rule it names (BR7). Append-only.
 *
 * @property int $id
 * @property int $listing_id
 * @property ListingStatus|null $from_status
 * @property ListingStatus $to_status
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property string|null $rule_code
 * @property string|null $note
 * @property CarbonImmutable $created_at
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class ListingStatusChange extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'listing_status_history';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new LogicException('The status history of an ad is append-only.');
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
            'from_status' => ListingStatus::class,
            'to_status' => ListingStatus::class,
            'actor_type' => ActorType::class,
            'actor_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
