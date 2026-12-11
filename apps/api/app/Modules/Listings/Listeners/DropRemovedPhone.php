<?php

declare(strict_types=1);

namespace App\Modules\Listings\Listeners;

use App\Modules\Identity\Events\MemberPhoneRemoved;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use Illuminate\Support\Facades\DB;

/**
 * A number left a member's account (removed by them, or released by staff): it comes off their
 * ads and drafts, so no ad offers a number its seller no longer holds (BR5). Reading an ad's
 * numbers already skips a released one (EloquentAdContacts); this also takes away the ad's
 * "call" and WhatsApp buttons when no number is left, and makes the website forget the page.
 */
final class DropRemovedPhone
{
    public function handle(MemberPhoneRemoved $event): void
    {
        $changed = DB::transaction(function () use ($event): array {
            $changed = [];
            // JSON columns are not searched the same way on every database: few ads per seller, so in PHP.
            $ads = Listing::withTrashed()->where('user_id', $event->userId)->lockForUpdate()->get(['id', 'public_id', 'user_id', 'contact_phone_ids', 'allow_whatsapp']);
            foreach ($ads as $ad) {
                $ids = array_map('intval', $ad->contact_phone_ids);
                if (! in_array($event->phoneId, $ids, true)) {
                    continue;
                }
                $left = array_values(array_filter($ids, static fn (int $id): bool => $id !== $event->phoneId));
                $ad->forceFill(['contact_phone_ids' => $left, 'allow_whatsapp' => $ad->allow_whatsapp && $left !== []])->save();
                $changed[] = $ad;
            }

            foreach (ListingDraft::query()->where('user_id', $event->userId)->lockForUpdate()->get() as $draft) {
                $payload = (array) $draft->payload;
                $ids = array_map('intval', (array) ($payload['contact']['phone_ids'] ?? []));
                if (! in_array($event->phoneId, $ids, true)) {
                    continue;
                }
                $payload['contact']['phone_ids'] = array_values(array_filter($ids, static fn (int $id): bool => $id !== $event->phoneId));
                $draft->forceFill(['payload' => $payload])->save();
            }

            return $changed;
        });

        foreach ($changed as $ad) {
            event(new ListingUpdated($ad->id, $ad->public_id, $ad->user_id));
        }
    }
}
