<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\I18n\ContactDetails;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Money\PriceParser;
use Illuminate\Validation\ValidationException;

/**
 * Steps 3 and 4 of the posting wizard (K-2-06, K-2-07; 09 §5.5), each checked with the rules the
 * ad will be saved with, and saved only when right (every step saves):
 *
 *   - details: the category's fields (Catalogue's AttributeRules), a title and a description with
 *     no phone number, email or link in them (07 §5), and a price read as people type it ("48.5
 *     lakhs"). A price outside the category's usual range must be confirmed: it catches bait
 *     prices and missing zeros. What a rent is for is one of the category's own fields.
 *   - place and contact: a district and a town; the seller's own verified numbers only (BR5);
 *     chat is always on (FR-M1), WhatsApp only with a number.
 */
final class DraftSteps
{
    public const int TITLE_MIN = 8;

    public const int TITLE_MAX = 80;

    public const int DESCRIPTION_MIN = 20;

    public const int DESCRIPTION_MAX = 5000;

    public const int PHONES_MAX = 3;

    public function __construct(
        private readonly AttributeRules $forms,
        private readonly Categories $categories,
        private readonly Places $places,
        private readonly Members $members,
        private readonly Markets $markets,
    ) {}

    /**
     * @param  array{values?: array<string, mixed>, title?: string|null, description?: string|null, price?: string|int|null, price_confirmed?: bool, negotiable?: bool}  $input
     *
     * @throws ValidationException details.* (details.values.<field>, details.title, details.price, details.price_confirmed…)
     */
    public function details(ListingDraft $draft, array $input): ListingDraft
    {
        $form = $this->forms->formOf($draft->category_id) ?? throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);
        $rules = $this->categories->postingById($draft->category_id);
        $locale = Locale::current();
        $errors = [];

        $check = $this->forms->check($form, $draft->ad_type, (array) ($input['values'] ?? []), $locale);
        foreach ($check->errors as $field => $message) {
            $errors["details.values.{$field}"] = $message;
        }

        $title = Text::normalize((string) ($input['title'] ?? ''), singleLine: true);
        $description = Text::normalize((string) ($input['description'] ?? ''));
        if (($problem = self::textProblem($title, self::TITLE_MIN, self::TITLE_MAX, 'title')) !== null) {
            $errors['details.title'] = $problem;
        }
        if (($problem = self::textProblem($description, self::DESCRIPTION_MIN, self::DESCRIPTION_MAX, 'description')) !== null) {
            $errors['details.description'] = $problem;
        }

        $typed = trim((string) ($input['price'] ?? ''));
        $price = $typed === '' ? null : PriceParser::parse($typed, $this->markets->default()->currency);
        $confirmed = (bool) ($input['price_confirmed'] ?? false);
        if ($typed === '' && ($rules->priceRequired ?? true) && $draft->ad_type !== AdType::Wanted) {
            $errors['details.price'] = __('listings::errors.price_required');
        } elseif ($typed !== '' && $price === null) {
            $errors['details.price'] = __('listings::errors.price_unreadable');
        } elseif ($price !== null && ! $confirmed && $rules !== null && self::unusual($price, $rules->priceMinMinor, $rules->priceMaxMinor)) {
            $errors['details.price_confirmed'] = __('listings::errors.price_unusual', [
                'min' => MoneyFormatter::format(Money::ofMinor((int) $rules->priceMinMinor, $price->currency), $locale),
                'max' => MoneyFormatter::format(Money::ofMinor((int) $rules->priceMaxMinor, $price->currency), $locale),
            ]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $draft->payload = [
            ...$draft->payload,
            'attributes' => $check->values,
            'details' => [
                'title' => $title,
                'description' => $description,
                'text_script' => Text::script($title.' '.$description)->value,
                'price_minor' => $price?->amountMinor,
                'price_confirmed' => $confirmed,
                'negotiable' => (bool) ($input['negotiable'] ?? false),
            ],
        ];
        DraftProgress::clear($draft, 'details');
        $draft->step = max($draft->step, 4);
        $draft->save();

        return $draft;
    }

    /**
     * @param  array{district?: string|null, city?: string|null}  $place
     * @param  array{phones?: array<array-key, string>, whatsapp?: bool}  $contact
     *
     * @throws ValidationException place.district, place.city, contact.phones.<n>, contact.whatsapp
     */
    public function placeAndContact(ListingDraft $draft, array $place, array $contact): ListingDraft
    {
        $errors = [];

        $district = $this->places->district((string) ($place['district'] ?? ''));
        $city = $district === null ? null : $this->places->cityIn($district->id, (string) ($place['city'] ?? ''));
        if ($district === null) {
            $errors['place.district'] = __('listings::errors.district_unknown');
        } elseif ($city === null) {
            $errors['place.city'] = __('listings::errors.city_unknown');
        }

        $member = $this->members->find($draft->user_id);
        $phoneIds = [];
        foreach (array_values((array) ($contact['phones'] ?? [])) as $i => $typed) {
            $phone = PhoneNumber::parse((string) $typed);
            $id = $phone === null ? null : $member?->phoneId($phone);
            if ($id === null) {
                $errors["contact.phones.{$i}"] = __('listings::errors.phone_not_verified');

                continue;
            }
            $phoneIds[] = $id;
        }
        $phoneIds = array_values(array_unique($phoneIds));
        $whatsapp = (bool) ($contact['whatsapp'] ?? false);
        if ($whatsapp && $phoneIds === []) {
            $errors['contact.whatsapp'] = __('listings::errors.whatsapp_needs_phone');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $draft->payload = [
            ...$draft->payload,
            'place' => ['district_id' => $district?->id, 'city_id' => $city?->id],
            'contact' => ['phone_ids' => $phoneIds, 'whatsapp' => $whatsapp],
        ];
        DraftProgress::clear($draft, 'place');
        $draft->step = max($draft->step, 5);
        $draft->save();

        return $draft;
    }

    private static function textProblem(string $text, int $min, int $max, string $what): ?string
    {
        $length = Text::length($text);

        return match (true) {
            $length < $min || $length > $max => __("listings::errors.{$what}_length", ['min' => $min, 'max' => $max]),
            ContactDetails::in($text) => __('listings::errors.no_contact_in_text'),
            default => null,
        };
    }

    private static function unusual(Money $price, ?int $min, ?int $max): bool
    {
        return ($min !== null && $price->amountMinor < $min) || ($max !== null && $price->amountMinor > $max);
    }
}
