<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Resources;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Listings\Actions\DraftPhotos;
use App\Modules\Listings\Actions\SubmitDraft;
use App\Modules\Listings\Actions\ValueLabels;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An unfinished ad of the posting wizard (K-2-02 to K-2-07): where it goes, the step it is at,
 * the values given so far with their names in the request's language, its photos, and the
 * details, place and contact once those steps are saved.
 *
 * @mixin ListingDraft
 */
final class DraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ListingDraft $draft */
        $draft = $this->resource;
        $locale = Locale::current();
        $rules = app(Categories::class)->postingById($draft->category_id);
        $payload = $draft->payload;
        $photos = app(DraftPhotos::class);

        $values = app(ValueLabels::class)->of($draft->category_id, (array) ($payload['attributes'] ?? []), $locale);

        return [
            'id' => (string) $draft->public_id,
            'category' => [
                'slug' => (string) ($rules->slug ?? ''),
                /** @var list<string> Names from the top category down: ["Vehicles", "Cars"]. */
                'path' => array_map('strval', $rules?->pathIn($locale) ?? []),
            ],
            'ad_type' => $draft->ad_type,
            // The ad this draft changes (K-2-14), or null for a new ad. Its category and kind cannot change.
            'listing_id' => $draft->listing_id === null ? null : (string) $draft->listing?->public_id,
            // The wizard step to continue at: 2 photos, 3 details, 4 place and contact, 5 check (09 §5.5).
            'step' => (int) $draft->step,
            /** @var list<array{key: string, field: string, value: mixed, label: string}> The values given so far: the field's name, the value as stored (an option, a number, a list, or {"value", "unit", "base"}), and as people read it ("Toyota", "1.5 acres", "Yes"). */
            'values' => $values,
            // Step 2: the photos, cover first (being processed, ready, or rejected with the reason).
            'photos' => PhotoResource::collection($photos->shown($draft)),
            /** @var array{min: int, max: int} How many photos the ad needs to be posted, and may have. */
            'photo_rules' => $photos->rules($draft),
            /** @var list<string> The steps still to do before posting: photos, details, place. Empty: ready to post. */
            'missing' => app(SubmitDraft::class)->missing($draft),
            /** @var array{title: string, description: string, price: array{amount_minor: int, currency: string, period: string|null}|null, price_confirmed: bool, negotiable: bool}|null Step 3, once saved. The price's `period`: what it is for on a rent or a hire, from the draft's values, as the ad will have it (K-2-10). */
            'details' => self::details($payload['details'] ?? null, SubmitDraft::pricePeriod((array) ($payload['attributes'] ?? []))),
            /** @var array{district: array{slug: string, name: string}, city: array{slug: string, name: string}}|null Step 4, once saved. */
            'place' => self::place($payload['place'] ?? null, $locale),
            /** @var array{chat: bool, phones: list<string>, whatsapp: bool}|null Step 4, once saved: chat is always on (FR-M1). */
            'contact' => self::contact($draft->user_id, $payload['contact'] ?? null),
            /** @var array{step: string, data: array<string, mixed>, saved_at: string}|null What was typed on a step and not yet saved by it (K-2-09): step "details" or "place", the form as typed, and when it was saved. The website starts that step from it. */
            'progress' => isset($payload['progress']) ? ['step' => (string) $payload['progress']['step'], 'data' => (array) $payload['progress']['data'], 'saved_at' => (string) $payload['progress']['saved_at']] : null,
            /** @var array{at: string|null, failed: array{code: string, message: string}|null} Posting later (K-5-07): when it will be sent for review (PUT …/schedule), or, when it could not be sent then, why (the code of the refusal, and a sentence to show). */
            'schedule' => [
                'at' => $draft->submit_at?->toIso8601ZuluString(),
                'failed' => $draft->schedule_error === null ? null : ['code' => (string) $draft->schedule_error, 'message' => (string) __('listings::errors.schedule_failed')],
            ],
            'created_at' => $draft->created_at?->toIso8601ZuluString(),
            'updated_at' => $draft->updated_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $details
     * @return array<string, mixed>|null
     */
    private static function details(?array $details, ?string $period): ?array
    {
        if ($details === null) {
            return null;
        }
        $minor = $details['price_minor'] ?? null;

        return [
            'title' => (string) ($details['title'] ?? ''),
            'description' => (string) ($details['description'] ?? ''),
            'price' => $minor === null ? null : ['amount_minor' => (int) $minor, 'currency' => app(Markets::class)->default()->currency->code, 'period' => $period],
            'price_confirmed' => (bool) ($details['price_confirmed'] ?? false),
            'negotiable' => (bool) ($details['negotiable'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $place
     * @return array<string, array{slug: string, name: string}>|null
     */
    private static function place(?array $place, Locale $locale): ?array
    {
        $places = app(Places::class);
        $district = isset($place['district_id']) ? $places->find((int) $place['district_id']) : null;
        $city = isset($place['city_id']) ? $places->find((int) $place['city_id']) : null;
        if ($district === null || $city === null) {
            return null;
        }

        return [
            'district' => ['slug' => $district->slug, 'name' => $district->name($locale)],
            'city' => ['slug' => $city->slug, 'name' => $city->name($locale)],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $contact
     * @return array{chat: bool, phones: list<string>, whatsapp: bool}|null
     */
    private static function contact(int $userId, ?array $contact): ?array
    {
        if ($contact === null) {
            return null;
        }
        $phones = app(Members::class)->find($userId)->verifiedPhones ?? [];
        $numbers = [];
        foreach ((array) ($contact['phone_ids'] ?? []) as $id) {
            if (isset($phones[(int) $id])) {
                $numbers[] = (string) PhoneNumber::parse($phones[(int) $id])?->national();
            }
        }

        return ['chat' => true, 'phones' => $numbers, 'whatsapp' => (bool) ($contact['whatsapp'] ?? false)];
    }
}
