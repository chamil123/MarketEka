<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A branch of a business (K-5-03): its name, town and street address, in the owner's order.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property int $city_id
 * @property string $address
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BusinessBranch extends Model
{
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'business_id' => 'integer', 'city_id' => 'integer', 'position' => 'integer',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
