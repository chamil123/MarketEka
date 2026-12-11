<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Jobs\ProcessShopLogo;
use App\Modules\Business\Models\Business;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Members;
use App\Shared\Http\ApiException;
use App\Shared\I18n\ContactDetails;
use App\Shared\I18n\Script;
use App\Shared\I18n\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A verified business's shop page (K-5-03, BIZ-02, BIZ-10), as its owner writes it: what it says
 * about itself (stored as written, with its script), its opening hours, its branches, the number it
 * takes WhatsApp chats on (one of the owner's verified numbers), and its logo. Like an ad's text,
 * none of it may hold phone numbers, email or web addresses (07 §5): buyers reach the shop through
 * the page's buttons. Staff never edit it; withdrawing the badge takes the page down.
 */
final readonly class ShopProfile
{
    /** The days of the week, Monday first, as `hours` keys them. */
    public const array DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function __construct(
        private Places $places,
        private Members $members,
        private ShopLogos $logos,
    ) {}

    /** The member's verified, open business, or an ApiException (409 shop_not_open). */
    public function ownBusiness(int $memberId): Business
    {
        $business = Business::query()->where('owner_user_id', $memberId)->first();
        if ($business === null || $business->verification_status !== 'verified' || $business->status !== 'active') {
            throw new ApiException('shop_not_open', 'business::errors.shop_not_open', 409);
        }

        return $business;
    }

    /**
     * Saves the shop's details, all at once.
     *
     * @param  array{about?: string|null, hours?: array<string, mixed>|null, branches?: list<array<string, mixed>>, whatsapp_phone_id?: int|null}  $input
     *
     * @throws ValidationException about, hours.<day>, branches, branches.<n>.name|city|address, whatsapp_phone_id
     */
    public function update(int $memberId, array $input): Business
    {
        $business = $this->ownBusiness($memberId);
        $errors = [];

        $about = Text::normalize((string) ($input['about'] ?? ''));
        $max = (int) config('members.shop.about_max', 1000);
        if (Text::length($about) > $max) {
            $errors['about'] = __('business::errors.about_long', ['max' => $max]);
        } elseif (ContactDetails::in($about)) {
            $errors['about'] = __('business::errors.no_contact_in_text');
        }

        $hours = null;
        if (isset($input['hours'])) {
            $hours = [];
            foreach (self::DAYS as $day) {
                $value = $input['hours'][$day] ?? null;
                if ($value === null) {
                    $hours[$day] = null;

                    continue;
                }
                $opens = is_array($value) ? (string) ($value['opens'] ?? '') : '';
                $closes = is_array($value) ? (string) ($value['closes'] ?? '') : '';
                if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $opens) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', $closes) !== 1 || $closes <= $opens) {
                    $errors["hours.{$day}"] = __('business::errors.hours');
                }
                $hours[$day] = ['opens' => $opens, 'closes' => $closes];
            }
            // Closed every day says nothing: the page then shows no hours.
            if (array_filter($hours) === []) {
                $hours = null;
            }
        }

        $branches = [];
        $given = $input['branches'] ?? [];
        if (count($given) > (int) config('members.shop.max_branches', 20)) {
            $errors['branches'] = __('business::errors.branches_many', ['max' => (int) config('members.shop.max_branches', 20)]);
        }
        foreach ($given as $index => $branch) {
            $name = Text::normalize((string) ($branch['name'] ?? ''), singleLine: true);
            $address = Text::normalize((string) ($branch['address'] ?? ''), singleLine: true);
            $district = $this->places->district((string) ($branch['district'] ?? ''));
            $city = $district === null ? null : $this->places->cityIn($district->id, (string) ($branch['city'] ?? ''));
            if (Text::length($name) < 2 || Text::length($name) > 80) {
                $errors["branches.{$index}.name"] = __('business::errors.branch_name');
            } elseif (ContactDetails::in($name)) {
                $errors["branches.{$index}.name"] = __('business::errors.no_contact_in_text');
            }
            if ($city === null) {
                $errors["branches.{$index}.city"] = __('business::errors.city');
            }
            if (Text::length($address) < 3 || Text::length($address) > 200) {
                $errors["branches.{$index}.address"] = __('business::errors.branch_address');
            } elseif (ContactDetails::in($address)) {
                $errors["branches.{$index}.address"] = __('business::errors.no_contact_in_text');
            }
            $branches[] = ['name' => $name, 'city_id' => $city->id ?? 0, 'address' => $address, 'position' => $index];
        }

        $phoneId = isset($input['whatsapp_phone_id']) ? (int) $input['whatsapp_phone_id'] : null;
        if ($phoneId !== null && ! array_key_exists($phoneId, $this->members->find($memberId)->verifiedPhones ?? [])) {
            $errors['whatsapp_phone_id'] = __('business::errors.whatsapp_phone');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($business, $about, $hours, $branches, $phoneId): void {
            $business->forceFill([
                'about' => $about === '' ? null : $about,
                'about_script' => $about === '' ? null : Text::script($about)->value,
                'hours' => $hours,
                'whatsapp_phone_id' => $phoneId,
            ])->save();
            $business->branches()->delete();
            foreach ($branches as $branch) {
                $business->branches()->create($branch);
            }
        });

        return $business->refresh();
    }

    /**
     * Takes a new logo: kept under `incoming/` until a worker has cleaned it (ProcessShopLogo).
     * The caller has checked its type and size.
     */
    public function setLogo(int $memberId, string $bytes): void
    {
        $business = $this->ownBusiness($memberId);
        $upload = strtolower((string) Str::ulid());
        $this->logos->disk()->put($this->logos->incomingKey($business, $upload), $bytes);
        ProcessShopLogo::dispatch($business->id, $upload);
    }

    public function removeLogo(int $memberId): void
    {
        $business = $this->ownBusiness($memberId);
        $old = $business->logo_key;
        $business->forceFill(['logo_key' => null])->save();
        $this->logos->delete($old);
    }

    /** The language tag of the text's script, for the page's `lang` attribute: si, ta, en, or null when mixed. */
    public static function languageOf(?string $script): ?string
    {
        return match (Script::tryFrom((string) $script)) {
            Script::Sinhala => 'si',
            Script::Tamil => 'ta',
            Script::Latin => 'en',
            default => null,
        };
    }
}
