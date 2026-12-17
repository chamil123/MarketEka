<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingEndingSoon;
use App\Modules\Listings\Models\Listing;

/**
 * Reminders before an ad ends (K-2-15, FR-L6): for each reminder day in config/listings.php (5,
 * then 1), every live or paused ad that ends within that many days and has not had that reminder
 * gets it, once. An ad within 1 day that never had the 5-day one gets only the 1-day one. Ads held
 * while their seller is suspended are left out.
 */
final class EndingReminders
{
    /** Sends the reminders that are due. Returns how many. */
    public function send(): int
    {
        $days = array_values(array_unique(array_map('intval', (array) config('listings.reminder_days', [5, 1]))));
        rsort($days);
        $sent = 0;

        foreach ($days as $index => $day) {
            $smaller = $days[$index + 1] ?? null;
            Listing::query()
                ->whereIn('status', [ListingStatus::Live->value, ListingStatus::Paused->value])
                ->whereNull('held_at')
                ->where('expires_at', '>', now())
                ->where('expires_at', '<=', now()->addDays($day))
                // Not yet reminded this day or closer, and not so close that a smaller reminder is due instead.
                ->where(static fn ($query) => $query->whereNull('reminded_days')->orWhere('reminded_days', '>', $day))
                ->when($smaller !== null, static fn ($query) => $query->where('expires_at', '>', now()->addDays((int) $smaller)))
                // An ad that runs again by itself does not end (K-5-07).
                ->whereNotIn('id', ListingStateMachine::renewable()->select('id'))
                ->orderBy('id')
                ->each(function (Listing $listing) use ($day, &$sent): void {
                    $listing->forceFill(['reminded_days' => $day])->save();
                    event(new ListingEndingSoon($listing->id, $listing->public_id, $listing->user_id, $listing->title, $day, $listing->expires_at ?? now()->toImmutable()));
                    $sent++;
                });
        }

        return $sent;
    }
}
