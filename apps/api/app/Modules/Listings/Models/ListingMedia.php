<?php

declare(strict_types=1);

namespace App\Modules\Listings\Models;

use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An ad photo (K-2-03, 11 §5 `listing_media`): of a draft while the ad is written, of the listing
 * once posted. Deleting the row deletes its files. Pruned (with their files): uploads never
 * confirmed or never processed, rejected photos, and photos of discarded drafts, after
 * config('media.photos.abandoned_hours').
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property int|null $draft_id
 * @property int|null $listing_id
 * @property string $kind
 * @property PhotoStatus $status
 * @property string|null $rejection
 * @property string $upload_type
 * @property int $upload_bytes
 * @property string|null $storage_key
 * @property string|null $screen_key 1280 px, for the ad page (K-3-19); null for photos processed before it
 * @property string|null $medium_key 800 px, for the ad page on most phones (10 Dec 2026); null for photos processed before it
 * @property string|null $thumb_key
 * @property int|null $width
 * @property int|null $height
 * @property int|null $bytes
 * @property string|null $phash
 * @property array<string, int>|null $quality brightness, light, contrast, sharpness (ImageQuality, K-7-05); null for photos processed before it
 * @property int $position
 * @property array<string, mixed>|null $moderation_flags
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ListingMedia extends Model
{
    use Prunable;

    protected $table = 'listing_media';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'image', 'status' => 'waiting', 'position' => 0];

    protected static function booted(): void
    {
        self::creating(static function (self $media): void {
            $media->public_id ??= (string) Str::ulid();
        });
        self::deleted(static function (self $media): void {
            app(PhotoFiles::class)->delete($media);
        });
    }

    /** @return BelongsTo<ListingDraft, $this> */
    public function draft(): BelongsTo
    {
        return $this->belongsTo(ListingDraft::class, 'draft_id');
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        $before = now()->subHours((int) config('media.photos.abandoned_hours', 24));

        return self::query()
            ->where('updated_at', '<', $before)
            ->where(static function (Builder $query): void {
                $query->where('status', '!=', PhotoStatus::Ready->value)
                    ->orWhere(static fn (Builder $orphan) => $orphan->whereNull('draft_id')->whereNull('listing_id'));
            });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'draft_id' => 'integer',
            'listing_id' => 'integer',
            'status' => PhotoStatus::class,
            'upload_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'position' => 'integer',
            'moderation_flags' => 'array',
            'quality' => 'array',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
