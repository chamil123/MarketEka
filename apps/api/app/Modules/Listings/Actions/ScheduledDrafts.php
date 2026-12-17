<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Posting later (K-5-07, LST-11): a finished new ad is sent for review at a time its seller
 * chose, from `listings.schedule.min_minutes` to `max_days` ahead [A]. It is sent exactly as
 * "Post" would send it (SubmitDraft, every check again), so it goes live only once reviewed.
 *
 * A draft that cannot be sent then keeps its reason (`schedule_error`, an error code) and waits
 * for its seller, who sees it on the draft [A]. A change to an ad is sent at once, never later.
 */
final readonly class ScheduledDrafts
{
    public function __construct(
        private SubmitDraft $submit,
        private Members $members,
    ) {}

    /**
     * Sets or clears the time.
     *
     * @throws ApiException schedule_new_only, schedule_incomplete (422)
     * @throws ValidationException at (schedule_time)
     */
    public function schedule(ListingDraft $draft, ?CarbonImmutable $at): ListingDraft
    {
        if ($at !== null) {
            if ($draft->listing_id !== null) {
                throw new ApiException('schedule_new_only', 'listings::errors.schedule_new_only', 422);
            }
            if ($this->submit->missing($draft) !== []) {
                throw new ApiException('schedule_incomplete', 'listings::errors.schedule_incomplete', 422);
            }
            $min = (int) config('listings.schedule.min_minutes');
            $days = (int) config('listings.schedule.max_days');
            if ($at->lessThan(now()->addMinutes($min)) || $at->greaterThan(now()->addDays($days))) {
                throw ValidationException::withMessages(['at' => __('listings::errors.schedule_time', ['min' => $min, 'days' => $days])]);
            }
        }
        $draft->forceFill(['submit_at' => $at, 'schedule_error' => null])->save();

        return $draft;
    }

    /** Sends the drafts whose time has come. Returns how many became ads. */
    public function sendDue(): int
    {
        $sent = 0;
        ListingDraft::query()->whereNotNull('submit_at')->where('submit_at', '<=', now())->orderBy('submit_at')->orderBy('id')
            ->each(function (ListingDraft $draft) use (&$sent): void {
                // Messages in the seller's language, as if they had pressed "Post".
                $locale = $this->members->find($draft->user_id)->locale ?? Locale::fallback();
                $before = App::getLocale();
                App::setLocale($locale->value);
                try {
                    $this->submit->submit($draft);
                    $sent++;
                } catch (ApiException $refused) {
                    $this->failed($draft, $refused->errorCode);
                } catch (ValidationException) {
                    $this->failed($draft, 'details_invalid');
                } catch (Throwable $fault) {
                    report($fault);
                    $this->failed($draft, 'unavailable');
                } finally {
                    App::setLocale($before);
                }
            });

        return $sent;
    }

    private function failed(ListingDraft $draft, string $code): void
    {
        ListingDraft::query()->whereKey($draft->id)->update(['submit_at' => null, 'schedule_error' => substr($code, 0, 40), 'updated_at' => now()]);
    }
}
