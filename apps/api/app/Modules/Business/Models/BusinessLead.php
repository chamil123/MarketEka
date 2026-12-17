<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Business\Contracts\LeadSource;
use App\Modules\Business\Contracts\LeadStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A lead (K-5-04, BIZ-05): a signed-in buyer who got in touch about an ad of a business's team, by
 * chat, the number shown or WhatsApp. One per business, ad and buyer.
 *
 * @property int $id
 * @property string $public_id
 * @property int $business_id
 * @property int $listing_id
 * @property int $seller_id the team member whose ad it is
 * @property int $buyer_id
 * @property string|null $conversation_ref the conversation's public id, once the buyer writes
 * @property CarbonImmutable|null $chat_first_at
 * @property CarbonImmutable|null $chat_last_at
 * @property CarbonImmutable|null $phone_first_at
 * @property CarbonImmutable|null $phone_last_at
 * @property CarbonImmutable|null $whatsapp_first_at
 * @property CarbonImmutable|null $whatsapp_last_at
 * @property LeadStatus $status
 * @property int|null $assigned_member_id
 * @property CarbonImmutable|null $waiting_since when the buyer's oldest unanswered message came
 * @property CarbonImmutable|null $answered_at the business's first answer
 * @property CarbonImmutable|null $alerted_at when the team was last told it waits
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BusinessLead extends Model
{
    protected $table = 'business_leads';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $lead): void {
            $lead->public_id ??= (string) Str::ulid();
        });
    }

    /** When the buyer used this way, first and last; null when they never did. */
    public function firstAt(LeadSource $source): ?CarbonImmutable
    {
        $value = $this->getAttribute($source->firstColumn());

        return $value instanceof CarbonImmutable ? $value : null;
    }

    public function lastAt(LeadSource $source): ?CarbonImmutable
    {
        $value = $this->getAttribute($source->lastColumn());

        return $value instanceof CarbonImmutable ? $value : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_id' => 'integer', 'listing_id' => 'integer', 'seller_id' => 'integer', 'buyer_id' => 'integer',
            'assigned_member_id' => 'integer', 'status' => LeadStatus::class,
            'chat_first_at' => 'immutable_datetime', 'chat_last_at' => 'immutable_datetime',
            'phone_first_at' => 'immutable_datetime', 'phone_last_at' => 'immutable_datetime',
            'whatsapp_first_at' => 'immutable_datetime', 'whatsapp_last_at' => 'immutable_datetime',
            'waiting_since' => 'immutable_datetime', 'answered_at' => 'immutable_datetime', 'alerted_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
