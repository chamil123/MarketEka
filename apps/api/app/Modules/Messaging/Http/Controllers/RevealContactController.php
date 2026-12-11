<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Messaging\Actions\RevealContact;
use App\Modules\Messaging\Models\ContactReveal;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class RevealContactController
{
    public function __construct(
        private readonly RevealContact $reveal,
        private readonly Members $members,
    ) {}

    /**
     * Shows the seller's numbers of a live ad (FR-M2, K-4-03), or the WhatsApp link: one tap, a
     * bot check for guests (send the widget's `bot_token`; without one a guest gets
     * bot_check_failed and should show the widget), 5 an hour for guests and 30 a day for members.
     * Seeing the same ad again within a day costs nothing.
     *
     * The WhatsApp link opens a chat with the seller's first number and a message ready to send, in
     * the request's language, naming the ad by its title (K-4-04). The message holds no link: we
     * teach members that a link in a message is a risk (BR11, K-4-05), so we do not put one in
     * theirs (D21 [A]).
     *
     * @unauthenticated
     *
     * @throws ApiException not_found, no_phone (the seller chose chat only), bot_check_failed (422)
     * @throws TooManyAttempts phone_reveal_guest, phone_reveal (429 with retry_after)
     */
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            // phone: show the numbers; whatsapp: the WhatsApp link to the first number.
            'kind' => ['required', Rule::in([ContactReveal::PHONE, ContactReveal::WHATSAPP])],
            // The token of the Turnstile widget (guests).
            'bot_token' => ['nullable', 'string', 'max:4096'],
        ]);

        // The member from the website's session or an app's token, when there is one; the limits count by them.
        Auth::shouldUse('sanctum');
        $viewer = Auth::user();
        $viewerId = $viewer === null ? null : (int) $viewer->getAuthIdentifier();
        // A suspended or banned member's open session counts as a guest's: the bot check and the
        // guest limit apply (security review, 9 Dec 2026).
        if ($viewerId !== null && ! ($this->members->find($viewerId)?->isActive() ?? false)) {
            $viewerId = null;
        }
        $ad = $this->reveal->reveal($id, (string) $data['kind'], $viewerId, $data['bot_token'] ?? null, $request);

        $phones = [];
        foreach ($ad->phones as $e164) {
            $phone = PhoneNumber::parse($e164);
            if ($phone !== null) {
                $phones[] = ['number' => $phone->national(), 'e164' => $phone->e164];
            }
        }
        $first = $ad->phones[0] ?? null;
        $whatsapp = null;
        if ($data['kind'] === ContactReveal::WHATSAPP && $ad->whatsapp && $first !== null) {
            $message = (string) __('messaging::contact.whatsapp_message', ['title' => Text::normalize($ad->title, singleLine: true)]);
            $whatsapp = 'https://wa.me/'.ltrim($first, '+').'?text='.rawurlencode($message);
        }

        return response()->json([
            'data' => [
                /** @var list<array{number: string, e164: string}> The numbers, as people read them (077 123 4567) and to dial (+94771234567). */
                'phones' => $data['kind'] === ContactReveal::PHONE ? $phones : [],
                // The WhatsApp link (https://wa.me/94…?text=…), with a message naming the ad in the request's language, when the seller welcomes WhatsApp and it was asked for.
                'whatsapp' => $whatsapp,
            ],
        ]);
    }
}
