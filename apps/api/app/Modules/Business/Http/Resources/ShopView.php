<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Actions\ShopLogos;
use App\Modules\Business\Actions\ShopProfile;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessBranch;
use App\Modules\Catalogue\Contracts\Places;
use App\Shared\I18n\Locale;

/** A shop's details (K-5-03) as the website shows them, in one language. */
final readonly class ShopView
{
    public function __construct(
        private Places $places,
        private ShopLogos $logos,
    ) {}

    /**
     * @return array{about: string|null, about_lang: string|null, logo: array{full: string, thumb: string}|null, hours: array{mon: array{opens: string, closes: string}|null, tue: array{opens: string, closes: string}|null, wed: array{opens: string, closes: string}|null, thu: array{opens: string, closes: string}|null, fri: array{opens: string, closes: string}|null, sat: array{opens: string, closes: string}|null, sun: array{opens: string, closes: string}|null}|null, branches: list<array{name: string, city: array{slug: string, name: string}, district: array{slug: string, name: string}|null, address: string}>}
     */
    public function details(Business $business, string $shopId, Locale $locale): array
    {
        return [
            'about' => $business->about,
            'about_lang' => ShopProfile::languageOf($business->about_script),
            'logo' => $this->logos->links($business, $shopId),
            // Each day "08:30" to "17:30" (closes may be "24:00"), or null when closed; null when not given.
            'hours' => is_array($business->hours) ? [
                'mon' => $this->day($business, 'mon'), 'tue' => $this->day($business, 'tue'), 'wed' => $this->day($business, 'wed'),
                'thu' => $this->day($business, 'thu'), 'fri' => $this->day($business, 'fri'), 'sat' => $this->day($business, 'sat'),
                'sun' => $this->day($business, 'sun'),
            ] : null,
            'branches' => $business->branches->map(function (BusinessBranch $branch) use ($locale): array {
                $city = $this->places->find($branch->city_id);
                $district = $city?->parentId === null ? null : $this->places->find($city->parentId);

                return [
                    'name' => $branch->name,
                    'city' => ['slug' => $city->slug ?? '', 'name' => $city?->name($locale) ?? ''],
                    'district' => $district === null ? null : ['slug' => $district->slug, 'name' => $district->name($locale)],
                    'address' => $branch->address,
                ];
            })->values()->all(),
        ];
    }

    /** @return array{opens: string, closes: string}|null */
    private function day(Business $business, string $day): ?array
    {
        $value = $business->hours[$day] ?? null;

        return is_array($value) ? ['opens' => (string) $value['opens'], 'closes' => (string) $value['closes']] : null;
    }
}
