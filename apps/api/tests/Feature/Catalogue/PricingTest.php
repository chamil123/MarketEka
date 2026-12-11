<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Models\Category;

/**
 * The price page (K-2-23, PAY-01; 08 MR1, BR2, BR3, BR9): everything is free at launch; how long
 * ads run comes from the catalogue as staff keep it; a price is published 30 days before it applies.
 */
it('says posting is free, how long most ads run, and which categories run for another time', function (): void {
    $data = $this->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'en'])->getJson('/api/v1/pricing')->assertOk()->json('data');

    expect($data['free'])->toBeTrue()
        ->and($data['currency'])->toBe('LKR')
        ->and($data['lifetime_days'])->toBe(60)
        ->and($data['notice_days'])->toBe(30)
        ->and(collect($data['exceptions'])->pluck('days')->all())->toBe([30]);

    // The categories that run 30 days are the rentals, by their names in the request's language.
    $rentals = Category::query()->where('ad_lifetime_days', 30)->where('status', 'active')->whereDoesntHave('children')->pluck('name_en')->all();
    expect($rentals)->not->toBeEmpty()
        ->and($data['exceptions'][0]['categories'])->toEqualCanonicalizing(array_values(array_unique($rentals)));

    $si = $this->withHeaders(['X-Locale' => 'si'])->getJson('/api/v1/pricing')->json('data.exceptions.0.categories.0');
    expect($si)->toMatch('/\p{Sinhala}/u');
});

it('follows the catalogue when staff change how long a category\'s ads run', function (): void {
    Category::query()->where('slug', 'cars')->update(['ad_lifetime_days' => 45]);
    CatalogueCache::bump();

    $exceptions = $this->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'en'])->getJson('/api/v1/pricing')->json('data.exceptions');

    expect(collect($exceptions)->firstWhere('days', 45)['categories'])->toBe([Category::query()->where('slug', 'cars')->value('name_en')]);
});
