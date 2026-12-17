<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\AdFlag;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Reserved and automatic renewal on an ad (K-5-07; BIZ-08, BIZ-09), for its seller (My ads) and
 * their business's team (K-5-05's tools). Neither changes what the ad says or its status, so
 * neither is reviewed; search and the ad page show the change at once.
 *
 * - Reserved: a live or paused ad [A]. Every seller may use it [A]: it tells buyers the truth.
 * - Automatic renewal: a live or paused ad of a business (a trader's) [A]. Switching it on starts
 *   the count of renewals in a row again.
 */
final readonly class AdFlags
{
    private const array SWITCHABLE = [ListingStatus::Live, ListingStatus::Paused];

    /** Whether the flag can be switched on the ad now. */
    public static function switchable(Listing $ad, AdFlag $flag): bool
    {
        return in_array($ad->status, self::SWITCHABLE, true) && ($flag !== AdFlag::AutoRenew || $ad->seller_kind === 'trader');
    }

    public static function isOn(Listing $ad, AdFlag $flag): bool
    {
        return match ($flag) {
            AdFlag::Reserved => $ad->reserved_at !== null,
            AdFlag::AutoRenew => $ad->auto_renew,
        };
    }

    /**
     * Switches the flag on one ad, under its lock. Returns the ad and whether anything changed.
     *
     * @param  list<int>  $sellerIds  whose ads the member may change: their own, or their team's (K-5-05)
     * @return array{0: Listing, 1: bool}
     *
     * @throws ApiException not_found (404), flag_not_switchable (409)
     */
    public function set(string $publicId, AdFlag $flag, bool $on, array $sellerIds): array
    {
        [$ad, $changed] = DB::transaction(function () use ($publicId, $flag, $on, $sellerIds): array {
            $ad = Listing::query()->where('public_id', $publicId)->whereIn('user_id', $sellerIds === [] ? [0] : $sellerIds)
                ->where('status', '!=', ListingStatus::Draft->value)->lockForUpdate()->first()
                ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if (! self::switchable($ad, $flag)) {
                throw new ApiException('flag_not_switchable', "listings::errors.flag_not_switchable_{$flag->value}", 409);
            }
            if (self::isOn($ad, $flag) === $on) {
                return [$ad, false];
            }
            match ($flag) {
                AdFlag::Reserved => $ad->reserved_at = $on ? now()->toImmutable() : null,
                AdFlag::AutoRenew => $ad->forceFill(['auto_renew' => $on, 'auto_renewals' => 0]),
            };
            $ad->save();

            return [$ad, true];
        });
        if ($changed) {
            event(new ListingUpdated($ad->id, $ad->public_id, $ad->user_id));
        }

        return [$ad, $changed];
    }
}
