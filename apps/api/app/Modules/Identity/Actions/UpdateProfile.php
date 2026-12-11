<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserProfile;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\ContactDetails;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member changes their own profile (ACC-04): the name others see, the language Marketeka writes
 * to them in, and their district. A name is a name: 2 to 40 letters, with no phone number, email
 * address or link in it, because a "name" is a common place to advertise a number (BR11 spirit).
 * Changes go into the audit log, as a name history helps with fraud reports.
 */
final class UpdateProfile
{
    public const int NAME_MIN = 2;

    public const int NAME_MAX = 40;

    public function __construct(
        private readonly Places $places,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param  array{display_name?: string|null, locale?: string, district?: string|null}  $changes  only the fields that change
     *
     * @throws ValidationException display_name, district
     */
    public function __invoke(User $user, array $changes): void
    {
        $before = $this->snapshot($user);
        $profile = $user->profile ?? new UserProfile(['user_id' => $user->id]);

        if (array_key_exists('display_name', $changes)) {
            $name = self::checkName($changes['display_name']);
            $user->display_name = $name;
            $user->display_name_script = $name === null ? null : Text::script($name)->value;
        }
        if (array_key_exists('locale', $changes)) {
            $user->locale = Locale::from((string) $changes['locale']);
        }
        if (array_key_exists('district', $changes)) {
            $slug = $changes['district'];
            $profile->district_id = $slug === null || $slug === '' ? null : ($this->places->district($slug)->id
                ?? throw ValidationException::withMessages(['district' => __('identity::errors.district_unknown')]));
        }

        DB::transaction(function () use ($user, $profile): void {
            $user->save();
            if ($profile->isDirty() || ! $profile->exists) {
                $profile->save();
            }
        });
        $user->setRelation('profile', $profile);

        $after = $this->snapshot($user);
        if ($after !== $before) {
            $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));
            $this->audit->record(
                'identity.member.profile_updated',
                'user',
                $user->id,
                before: array_intersect_key($before, array_flip($changed)),
                after: array_intersect_key($after, array_flip($changed)),
                actor: Actor::user($user->id),
            );
        }
    }

    /** @throws ValidationException */
    private static function checkName(?string $typed): ?string
    {
        $name = Text::normalize((string) $typed, singleLine: true);
        if ($name === '') {
            return null;
        }

        $length = Text::length($name);
        $error = match (true) {
            $length < self::NAME_MIN || $length > self::NAME_MAX => __('identity::errors.name_length', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]),
            preg_match('/\p{L}/u', $name) !== 1 => __('identity::errors.name_letters'),
            self::looksLikeContact($name) => __('identity::errors.name_contact'),
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages(['display_name' => $error]);
        }

        return $name;
    }

    private static function looksLikeContact(string $name): bool
    {
        $digits = preg_replace('/[\s\-().]/u', '', $name) ?? '';

        // A name has no long numbers at all; emails and links as everywhere else (ContactDetails).
        return preg_match('/\d{5,}/', $digits) === 1 || str_contains($name, '@') || ContactDetails::in($name);
    }

    /** @return array{display_name: string|null, locale: string, district: string|null} */
    private function snapshot(User $user): array
    {
        $districtId = $user->profile?->district_id;

        return [
            'display_name' => $user->display_name,
            'locale' => $user->locale->value,
            'district' => $districtId === null ? null : $this->places->find($districtId)?->slug,
        ];
    }
}
