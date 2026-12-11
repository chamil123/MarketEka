<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * A member's ads and unfinished ads (K-4-18; 11 §5).
 *
 * Closing: every ad leaves the site and search at once, as when a seller deletes it (K-2-14),
 * and unfinished ads are discarded with their photos.
 *
 * Erasing: each ad keeps what price guidance and the moderation record need (category, fields,
 * price, place, dates, history, figures) and loses its text, contact numbers, private fields and
 * photo files (11 §5 "anonymised: seller link, contact data and text removed"); the seller link
 * points at the anonymised account. An ad staff removed under a rule keeps its text and photos as
 * the evidence of that decision, for the decision's own period (3 years, 11 §10) [A].
 */
final readonly class ListingsPersonalData implements PersonalData
{
    public function __construct(
        private Categories $categories,
        private Places $places,
        private DraftPhotos $photos,
        private PhotoFiles $files,
    ) {}

    public function name(): string
    {
        return 'listings';
    }

    public function export(int $memberId): array
    {
        $ads = Listing::query()->withTrashed()->with('statusHistory')->where('user_id', $memberId)
            ->where('status', '!=', ListingStatus::Draft->value)->orderBy('id')->get();
        $drafts = ListingDraft::query()->where('user_id', $memberId)->orderBy('id')->get();

        return array_filter([
            'ads' => $ads->map(fn (Listing $ad): array => [
                'id' => $ad->public_id,
                'title' => $ad->title,
                'description' => $ad->description,
                'category' => implode(' › ', $this->categories->postingById($ad->category_id)?->pathIn(Locale::English) ?? []),
                'kind' => $ad->ad_type->value,
                'price' => $ad->price_minor,
                'price_period' => $ad->price_period,
                'negotiable' => $ad->is_negotiable,
                'condition' => $ad->condition,
                'place' => implode(', ', array_filter([$this->placeName($ad->city_id), $this->placeName($ad->district_id)])),
                'details' => $ad->attribute_values,
                'private_details' => $ad->private_values,
                'chat' => $ad->allow_chat,
                'whatsapp' => $ad->allow_whatsapp,
                'photos' => $ad->media_count,
                'status' => $ad->status->value,
                'posted_at' => self::time($ad->created_at),
                'published_at' => self::time($ad->published_at),
                'ends_at' => self::time($ad->expires_at),
                'sold_at' => self::time($ad->sold_at),
                'deleted_at' => self::time($ad->deleted_at),
                'history' => $ad->statusHistory->map(static fn (ListingStatusChange $change): array => [
                    'status' => $change->to_status->value,
                    'rule' => $change->rule_code,
                    'at' => self::time($change->created_at),
                ])->values()->all(),
            ])->all(),
            'unfinished_ads' => $drafts->map(fn (ListingDraft $draft): array => [
                'category' => implode(' › ', $this->categories->postingById($draft->category_id)?->pathIn(Locale::English) ?? []),
                'kind' => $draft->ad_type->value,
                'change_of' => $draft->listing_id === null ? null : Listing::query()->withTrashed()->whereKey($draft->listing_id)->value('public_id'),
                'details' => $draft->payload,
                'started_at' => self::time($draft->created_at),
            ])->all(),
        ], static fn (array $rows): bool => $rows !== []);
    }

    public function close(int $memberId): void
    {
        foreach (ListingDraft::query()->where('user_id', $memberId)->get() as $draft) {
            $this->photos->discardAll($draft);
            $draft->delete();
        }
        foreach (Listing::query()->where('user_id', $memberId)->get() as $ad) {
            $ad->delete();
            event(new ListingDeleted($ad->id, $ad->public_id, $ad->user_id, $ad->status));
        }
    }

    public function erase(int $memberId): int
    {
        $this->close($memberId);
        $rows = 0;
        foreach (Listing::query()->withTrashed()->where('user_id', $memberId)->get() as $ad) {
            $evidence = $ad->status === ListingStatus::Removed;
            $ad->forceFill(['contact_phone_ids' => [], 'private_values' => null]);
            if (! $evidence) {
                $ad->forceFill(['title' => '', 'description' => '', 'text_script' => null, 'slug' => 'ad']);
                foreach (ListingMedia::query()->where('listing_id', $ad->id)->whereNotNull('storage_key')->get() as $media) {
                    $this->files->delete($media);
                    $media->forceFill(['storage_key' => null, 'screen_key' => null, 'medium_key' => null, 'thumb_key' => null])->save();
                }
            }
            $ad->saveQuietly();
            $rows++;
        }

        return $rows;
    }

    private function placeName(?int $id): ?string
    {
        return $id === null ? null : $this->places->find($id)?->name(Locale::English);
    }

    private static function time(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : CarbonImmutable::instance($time)->toIso8601ZuluString();
    }
}
