<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the outbound log (11 §11). Status: sent, failed, refused.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $channel
 * @property string $template
 * @property string $class
 * @property string $destination_hash
 * @property string $status
 * @property string $provider
 * @property string|null $provider_ref
 * @property string|null $failure
 * @property int $cost_minor
 * @property CarbonImmutable|null $created_at
 */
final class OutboundMessageLog extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'outbound_messages';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'cost_minor' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
