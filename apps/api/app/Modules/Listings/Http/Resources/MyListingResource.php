<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Resources;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Actions\AdFlags;
use App\Modules\Listings\Actions\EditListing;
use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Actions\ReviewTimes;
use App\Modules\Listings\Actions\Stats\ListingStatistics;
use App\Modules\Listings\Contracts\AdFlag;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\ActorType;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the member's own ads, as its status page shows it (K-2-08; 09 §5.5 "after posting"):
 * where it is (submitted, in review, live, returned with the rule and the reason), when each
 * step happened, and how long review usually takes; and its figures for the seller (K-4-16).
 *
 * @mixin Listing
 */
final class MyListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;
        $locale = Locale::current();
        $category = app(Categories::class)->postingById($listing->category_id);
        $places = app(Places::class);
        $city = $listing->city_id === null ? null : $places->find($listing->city_id);
        $district = $listing->district_id === null ? null : $places->find($listing->district_id);
        $cover = $listing->media->firstWhere('id', $listing->cover_media_id);
        $history = $listing->statusHistory;
        $rules = app(RuleCodes::class);
        $members = app(Members::class);
        $sent = $history->filter(static fn (ListingStatusChange $change): bool => $change->to_status === ListingStatus::PendingReview)->last();

        return [
            'id' => (string) $listing->public_id,
            // The public page's address part, /{lang}/ad/{slug}-{id}, once the ad is live.
            'slug' => (string) $listing->slug,
            // draft, pending_review (in review), live, returned (to fix), paused, sold, expired, removed.
            'status' => $listing->status,
            // True while the ad is off the site because of decisions on the account (a suspension, or a
            // block from 5 strikes, K-2-21): buyers do not see it, whatever its status. It comes back by itself.
            'held' => $listing->held_at !== null,
            'title' => (string) $listing->title,
            'category' => [
                'slug' => (string) ($category->slug ?? ''),
                /** @var list<string> Names from the top category down. */
                'path' => array_map('strval', $category?->pathIn($locale) ?? []),
            ],
            'ad_type' => $listing->ad_type,
            'price' => $listing->price_minor === null ? null : ['amount_minor' => (int) $listing->price_minor, 'currency' => (string) $listing->currency],
            // What a rent is for: night, day, month or year; null for other ads.
            'price_period' => $listing->price_period === null ? null : (string) $listing->price_period,
            /** @var array{district: string, city: string}|null The place's names in the request's language. */
            'place' => $city === null || $district === null ? null : ['district' => $district->name($locale), 'city' => $city->name($locale)],
            // The cover's thumbnail (a link that works for an hour); null without photos.
            'cover_url' => $cover === null ? null : app(PhotoFiles::class)->link($cover, 'thumb'),
            'photo_count' => (int) $listing->media_count,
            'review' => [
                /** @var ReviewMode risk_based or always_manual: at launch a person checks every new ad. */
                'mode' => $category === null ? ReviewMode::AlwaysManual : $category->reviewMode,
                // About how long a review takes now, in minutes (the last week's median).
                'usual_minutes' => (int) app(ReviewTimes::class)->usualMinutes(),
            ],
            /** @var list<array{status: ListingStatus, at: string, rule_code: string|null, rule: array{title: string, explanation: string, fix_hint: string|null}|null, reason: string|null, by_team: array{name: string|null}|null}> Each change, the oldest first. A return or removal by staff names the published rule (its title, why, and how to fix it, in the request's language) and says what to change. `by_team`: someone in the seller's business team made the change (K-5-05), with the name they chose. */
            'history' => $history->map(static function (ListingStatusChange $change) use ($rules, $locale, $listing, $members): array {
                $rule = $change->rule_code === null ? null : $rules->find($change->rule_code);
                $byTeam = $change->actor_type === ActorType::User && $change->actor_id !== null && $change->actor_id !== $listing->user_id;

                return [
                    'status' => $change->to_status,
                    'at' => $change->created_at->toIso8601ZuluString(),
                    'rule_code' => $change->rule_code,
                    'rule' => $rule === null ? null : ['title' => $rule->title($locale), 'explanation' => $rule->explanation($locale), 'fix_hint' => $rule->fixHint($locale)],
                    'reason' => $change->actor_type === ActorType::Staff && $change->to_status->needsRule() ? $change->note : null,
                    'by_team' => $byTeam ? ['name' => $members->find((int) $change->actor_id)?->displayName] : null,
                ];
            })->values()->all(),
            // Marked reserved for a buyer (K-5-07): it stays on the site, labelled so.
            'reserved' => $listing->reserved_at !== null,
            // A business's ad that runs again by itself when it ends (K-5-07; set by the business's team).
            'auto_renew' => (bool) $listing->auto_renew,
            /** @var array{edit: bool, pause: bool, resume: bool, sold: bool, renew: bool, delete: bool, reserve: bool} What the seller may do with it now (K-2-14); `reserve`: mark it reserved or available (POST …/reserved, K-5-07). */
            'actions' => [
                'edit' => EditListing::editable($listing),
                'pause' => $listing->status === ListingStatus::Live,
                'resume' => $listing->status === ListingStatus::Paused && ($listing->expires_at === null || $listing->expires_at->isFuture()),
                'sold' => in_array($listing->status, [ListingStatus::Live, ListingStatus::Paused], true),
                'renew' => $listing->status === ListingStatus::Expired,
                'delete' => true,
                'reserve' => AdFlags::switchable($listing, AdFlag::Reserved),
            ],
            // The draft that changes this ad, while one is open: continue it at /post/{id}.
            'editing' => ListingDraft::query()->where('listing_id', $listing->id)->value('public_id'),
            /** @var array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, days: list<array{date: string, views: int}>} Its figures since it was posted (K-4-16): views of its page (a visitor once a day), numbers shown, WhatsApp opened, conversations started, saves less removals; and its views on each of the last 7 days in the market's time, the oldest first. Counts reach these within about a minute. */
            'stats' => app(ListingStatistics::class)->of((int) $listing->id),
            'submitted_at' => $sent?->created_at->toIso8601ZuluString(),
            'published_at' => $listing->published_at?->toIso8601ZuluString(),
            'expires_at' => $listing->expires_at?->toIso8601ZuluString(),
            'created_at' => $listing->created_at?->toIso8601ZuluString(),
        ];
    }
}
