<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use App\Shared\Audit\AppendOnlyBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A price an ad had from a moment on (11 §5): for price-drop alerts and price statistics.
 * Append-only.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $price_minor
 * @property CarbonImmutable $changed_at
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class ListingPriceChange extends Model
{
    public $timestamps = false;

    protected $table = 'listing_price_history';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new LogicException('The price history of an ad is append-only.');
        };

        self::updating($refuse);
        self::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['listing_id' => 'integer', 'price_minor' => 'integer', 'changed_at' => 'immutable_datetime'];
    }
}
