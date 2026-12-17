<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use App\Modules\Catalogue\Contracts\AdType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An unfinished ad in the posting wizard (11 §5, 09 §5.5: every step saves), so a seller can
 * resume on another device. Deleted 30 days after its last change.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property int|null $listing_id the ad this draft changes (K-2-14); null for a new ad
 * @property int $category_id
 * @property AdType $ad_type
 * @property array{attributes?: array<string, mixed>, details?: array<string, mixed>, place?: array<string, int|null>, contact?: array{phone_ids?: list<int>, whatsapp?: bool}, removed_media?: list<int>, progress?: array{step: string, data: array<string, mixed>, saved_at: string}} $payload
 * @property int $step
 * @property CarbonImmutable|null $submit_at sent for review then, by listings:submit-scheduled (K-5-07)
 * @property string|null $schedule_error why it could not be sent then: an error code
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, ListingMedia> $media
 */
final class ListingDraft extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $draft): void {
            $draft->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * The draft's photos, cover first (K-2-03). Discarding a draft through the API deletes them
     * with their files; a pruned draft leaves them to ListingMedia's own pruning.
     *
     * @return HasMany<ListingMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(ListingMedia::class, 'draft_id')->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'listing_id' => 'integer',
            'category_id' => 'integer',
            'ad_type' => AdType::class,
            'payload' => 'array',
            'step' => 'integer',
            'submit_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
