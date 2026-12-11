<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Changing an ad (K-2-14, FR-L5), and fixing a returned one (BR7: "fix and resubmit"): the ad
 * opens as a draft of the posting wizard, filled from it, so the seller changes only what they
 * need with the same steps and checks. SubmitDraft applies it when they save.
 *
 * The ad's photos join the draft but stay the ad's: removing one in the draft only marks it, and
 * it is deleted when the change is saved. Discarding the draft leaves the ad as it was.
 */
final class EditListing
{
    /** Ads a seller may change: on the site, paused, or returned to fix. */
    public const array EDITABLE = [ListingStatus::Live, ListingStatus::Paused, ListingStatus::Returned];

    public static function editable(Listing $listing): bool
    {
        return in_array($listing->status, self::EDITABLE, true);
    }

    /**
     * The draft that changes this ad: the one already open, or a new one.
     *
     * @throws ApiException edit_not_allowed (409) while the ad is in review, sold, ended or removed
     */
    public function start(Listing $listing): ListingDraft
    {
        if (! self::editable($listing)) {
            throw new ApiException('edit_not_allowed', 'listings::errors.edit_not_allowed', 409);
        }
        $open = ListingDraft::query()->where('listing_id', $listing->id)->first();
        if ($open !== null) {
            return $open;
        }

        return DB::transaction(function () use ($listing): ListingDraft {
            $draft = ListingDraft::query()->create([
                'user_id' => $listing->user_id,
                'listing_id' => $listing->id,
                'category_id' => $listing->category_id,
                'ad_type' => $listing->ad_type,
                'payload' => [
                    'attributes' => [...$listing->attribute_values, ...($listing->private_values ?? [])],
                    'details' => [
                        'title' => $listing->title,
                        'description' => $listing->description,
                        'text_script' => $listing->text_script,
                        'price_minor' => $listing->price_minor,
                        // The price was accepted when the ad was posted.
                        'price_confirmed' => true,
                        'negotiable' => $listing->is_negotiable,
                    ],
                    'place' => ['district_id' => $listing->district_id, 'city_id' => $listing->city_id],
                    'contact' => ['phone_ids' => array_map('intval', $listing->contact_phone_ids), 'whatsapp' => $listing->allow_whatsapp],
                    'removed_media' => [],
                ],
                'step' => 5,
            ]);
            ListingMedia::query()->where('listing_id', $listing->id)->where('status', PhotoStatus::Ready->value)->update(['draft_id' => $draft->id]);

            return $draft;
        });
    }
}
