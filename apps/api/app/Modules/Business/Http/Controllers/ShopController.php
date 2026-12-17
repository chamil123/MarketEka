<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\ShopLogos;
use App\Modules\Business\Http\Resources\ShopView;
use App\Modules\Business\Models\Business;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Reviews\SellerRatings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A verified business's shop page (K-5-03, BIZ-02, BIZ-10), by its owner's public id (the same id
 * as their seller profile): who it is, what it says about itself, its logo, hours and branches,
 * and a WhatsApp button. Its ads come from the seller profile (GET /api/v1/sellers/{id}). Only
 * while the business is verified and open, and its owner's account active.
 */
final class ShopController
{
    public function __construct(
        private readonly Members $members,
        private readonly Places $places,
        private readonly ShopView $view,
        private readonly ShopLogos $logos,
    ) {}

    /**
     * A shop's page.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404)
     */
    public function show(string $id): JsonResponse
    {
        [$owner, $business] = $this->shop($id);
        $locale = Locale::current();
        $city = $business->city_id === null ? null : $this->places->find($business->city_id);

        return response()->json([
            'data' => [
                // The owner's public id: the shop's address (/shop/{id}) and their seller profile's.
                'id' => $owner->publicId,
                // The name staff checked against its registration papers.
                'name' => $business->name,
                'type' => $business->type->value,
                'type_label' => $business->type->label($locale),
                'city' => $city === null ? null : ['id' => $city->id, 'name' => $city->name($locale)],
                'verified_at' => $business->verified_at?->toIso8601ZuluString(),
                ...$this->view->details($business, $owner->publicId, $locale),
                // Whether the shop takes WhatsApp chats (POST /api/v1/shops/{id}/whatsapp gives the link).
                'whatsapp' => $this->whatsappNumber($owner, $business) !== null,
                /** @var array{count: int, average: float|null}|null The published reviews of the team's sellers together (K-5-09): how many, and the average once there are enough. Null while reviews are off. */
                'rating' => app(Features::class)->enabled('reviews') ? app(SellerRatings::class)->ofMany([$owner->id, ...app(Affiliations::class)->teamOf($owner->id)], together: true)[0]->toArray() : null,
            ],
        ]);
    }

    /**
     * The link that opens a WhatsApp chat with the shop, with a message naming it ready to send,
     * in the request's language. The message holds no link (BR11).
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404: no shop, or it takes no WhatsApp chats)
     */
    public function whatsapp(string $id): JsonResponse
    {
        [$owner, $business] = $this->shop($id);
        $number = $this->whatsappNumber($owner, $business) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        $message = (string) __('business::shop.whatsapp_message', ['name' => Text::normalize($business->name, singleLine: true)]);

        return response()->json([
            'data' => [
                // https://wa.me/94…?text=…
                'link' => 'https://wa.me/'.ltrim($number->e164, '+').'?text='.rawurlencode($message),
            ],
        ]);
    }

    /**
     * A shop's logo, cleaned of metadata: `full` (512 px) or `thumb` (128 px), WebP. Its address
     * changes when the logo does, so browsers keep it for a day.
     *
     * @unauthenticated
     */
    public function logo(string $id, string $variant): Response
    {
        [, $business] = $this->shop($id);
        $key = $this->logos->keyOf($business, $variant);
        $disk = $this->logos->disk();
        if ($key === null || ! $disk->exists($key)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return response((string) $disk->get($key), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{0: MemberData, 1: Business} */
    private function shop(string $id): array
    {
        $owner = $this->members->findByPublicId($id);
        $business = $owner === null ? null : Business::query()->with('branches')->where('owner_user_id', $owner->id)->first();
        if ($owner === null || ! $owner->isActive() || $business === null || $business->verification_status !== 'verified' || $business->status !== 'active') {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return [$owner, $business];
    }

    private function whatsappNumber(MemberData $owner, Business $business): ?PhoneNumber
    {
        $e164 = $business->whatsapp_phone_id === null ? null : ($owner->verifiedPhones[$business->whatsapp_phone_id] ?? null);

        return $e164 === null ? null : PhoneNumber::parse($e164);
    }
}
