<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A seller's number shown, or WhatsApp opened, on one ad (K-4-03). Kept 12 months (11 §7).
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $viewer_user_id
 * @property string|null $viewer_fingerprint
 * @property string $kind phone or whatsapp
 * @property string $ip_hash
 * @property CarbonImmutable $created_at
 */
final class ContactReveal extends Model
{
    public const string PHONE = 'phone';

    public const string WHATSAPP = 'whatsapp';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'viewer_user_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
