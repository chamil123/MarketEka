<?php

declare(strict_types=1);

namespace App\Modules\Trust\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A member's review of a seller about one ad (K-5-09, TRS-06; 11 §8). Never edited by staff:
 * they publish a held review, or hide one with a rule code.
 *
 * @property int $id
 * @property string $public_id
 * @property int $listing_id
 * @property int|null $reviewer_id null once the reviewer erased their account
 * @property int $seller_id
 * @property int|null $business_id
 * @property int $rating 1 to 5
 * @property list<string>|null $tags
 * @property string|null $body
 * @property string|null $text_script
 * @property string $status published, held, hidden
 * @property string|null $hold_reason
 * @property string|null $rule_code
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property int $report_count
 * @property CarbonImmutable|null $reported_at
 * @property string|null $seller_reply
 * @property string|null $reply_script
 * @property CarbonImmutable|null $replied_at
 * @property string $evidence_kind chat or reveal
 * @property int $evidence_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Review extends Model
{
    public const string PUBLISHED = 'published';

    public const string HELD = 'held';

    public const string HIDDEN = 'hidden';

    protected $table = 'reviews';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::creating(static function (self $review): void {
            $review->public_id ??= (string) Str::ulid();
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer', 'reviewer_id' => 'integer', 'seller_id' => 'integer', 'business_id' => 'integer',
            'rating' => 'integer', 'tags' => 'array', 'decided_by' => 'integer', 'decided_at' => 'immutable_datetime',
            'report_count' => 'integer', 'reported_at' => 'immutable_datetime', 'replied_at' => 'immutable_datetime',
            'evidence_id' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
