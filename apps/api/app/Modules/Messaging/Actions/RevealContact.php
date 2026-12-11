<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Listings\Contracts\AdContact;
use App\Modules\Listings\Contracts\AdContacts;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Messaging\Events\ContactRevealed;
use App\Modules\Messaging\Models\ContactReveal;
use App\Shared\Http\ApiException;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Security\BotCheck;
use Illuminate\Http\Request;

/**
 * Shows a seller's number, or opens WhatsApp, one tap at a time (FR-M2, K-4-03; 12 §1.5): guests
 * pass a bot check and may see 5 numbers an hour, members 30 a day (config/limits.php). Each
 * reveal is logged for the seller's lead counts, without the viewer's address (only a keyed
 * hash). Seeing the same ad's number again within a day costs nothing and is not logged twice.
 * A seller sees their own ad's number freely.
 */
final class RevealContact
{
    /** A viewer who saw an ad's number this recently sees it again without counting. */
    private const int AGAIN_HOURS = 24;

    public function __construct(
        private readonly AdContacts $ads,
        private readonly BotCheck $bots,
        private readonly Limits $limits,
        private readonly AdStats $stats,
    ) {}

    /**
     * @param  string  $kind  ContactReveal::PHONE or ContactReveal::WHATSAPP
     *
     * @throws ApiException not_found (the ad is not live), no_phone (the seller chose chat only), bot_check_failed (422, guests)
     * @throws TooManyAttempts phone_reveal_guest, phone_reveal
     */
    public function reveal(string $adId, string $kind, ?int $viewerId, ?string $botToken, Request $request): AdContact
    {
        $ad = $this->ads->of($adId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($ad->phones === [] || ($kind === ContactReveal::WHATSAPP && ! $ad->whatsapp)) {
            throw new ApiException('no_phone', 'messaging::errors.no_phone', 404);
        }
        if ($viewerId !== null && $viewerId === $ad->sellerId) {
            return $ad;
        }

        $ipHash = self::keyed((string) $request->ip());
        $seen = ContactReveal::query()->where('listing_id', $ad->listingId)->where('kind', $kind)
            ->where('created_at', '>=', now()->subHours(self::AGAIN_HOURS))
            ->where(static fn ($query) => $viewerId !== null ? $query->where('viewer_user_id', $viewerId) : $query->whereNull('viewer_user_id')->where('ip_hash', $ipHash))
            ->exists();
        if ($seen) {
            return $ad;
        }

        if ($viewerId === null && ! $this->bots->passes($botToken, $request->ip())) {
            throw new ApiException('bot_check_failed', 'messaging::errors.bot_check_failed', 422, ['bot_token' => [__('messaging::errors.bot_check_failed')]]);
        }
        $this->limits->hit($viewerId === null ? 'phone_reveal_guest' : 'phone_reveal', $request);

        $device = $request->cookie((string) config('members.device_cookie', 'marketeka_device'));
        ContactReveal::query()->create([
            'listing_id' => $ad->listingId,
            'viewer_user_id' => $viewerId,
            'viewer_fingerprint' => is_string($device) && $device !== '' ? self::keyed($device) : null,
            'kind' => $kind,
            'ip_hash' => $ipHash,
            'created_at' => now(),
        ]);
        event(new ContactRevealed($ad->listingId, $ad->publicId, $ad->sellerId, $viewerId, $kind));
        // For the seller's figures (K-4-16): the same reveals as the log, once a viewer a day.
        $this->stats->count($ad->listingId, $kind === ContactReveal::WHATSAPP ? AdStat::WhatsApp : AdStat::Reveal);

        return $ad;
    }

    /** A keyed hash: the same value gives the same hash here, and nothing outside can reverse it. */
    private static function keyed(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
