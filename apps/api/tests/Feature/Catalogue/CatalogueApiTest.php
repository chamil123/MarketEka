<?php

declare(strict_types=1);

// The catalogue is seeded once per test process (tests/TestCase.php).

it('lists open categories in the reader\'s language, leaving out those not open yet', function (): void {
    $response = $this->getJson('/api/v1/categories', ['X-Locale' => 'si'])->assertOk();

    $top = collect($response->json('data'));
    expect($top->pluck('key')->all())->not->toContain('services', 'jobs')
        ->and($top->firstWhere('key', 'vehicles')['name'])->toBe('වාහන')
        // The website's icon for each top category comes from the catalogue (K-1-09).
        ->and($top->pluck('icon', 'key')->only(['vehicles', 'property', 'other'])->all())->toBe(['vehicles' => 'car', 'property' => 'house', 'other' => 'box'])
        ->and(collect($top->firstWhere('key', 'vehicles')['children'])->pluck('key')->all())
        ->toContain('vehicles.cars')->not->toContain('vehicles.services');
});

it('describes a category\'s posting form, with options in the reader\'s language', function (): void {
    $data = $this->getJson('/api/v1/categories/cars/form', ['X-Locale' => 'ta'])->assertOk()->json('data');

    expect($data['category'])->toMatchArray([
        'key' => 'vehicles.cars', 'name' => 'கார்கள்', 'ad_types' => ['sell', 'wanted'],
        'price_required' => true, 'currency' => 'LKR', 'photo_max' => 10, 'ad_lifetime_days' => 60,
    ])->and($data['category']['safety_notice']['checklist'])->not->toBeEmpty();

    $fields = collect($data['fields'])->keyBy('key');
    expect($fields->keys()->first())->toBe('condition')
        ->and(collect($fields['condition']['options'])->pluck('value')->all())->toBe(['new', 'used', 'reconditioned'])
        ->and($fields['vehicle_brand']['label'])->toBe('வர்த்தக நாமம்')
        ->and($fields['vehicle_model']['depends_on'])->toBe('vehicle_brand')
        ->and(collect($fields['vehicle_model']['options'])->firstWhere('value', 'toyota_axio'))->toBe(['value' => 'toyota_axio', 'label' => 'Axio', 'parent' => 'toyota'])
        ->and($fields['mileage_km']['required_unless'])->toBe(['condition' => ['new']])
        ->and($fields['mileage_km']['units'])->toBe([['key' => 'km', 'label' => 'கி.மீ.']])
        ->and($fields['chassis_no']['private'])->toBeTrue()
        // toEqual, not toBe: MySQL reorders the keys of JSON objects, so clients must not rely on order
        ->and($fields['year_made']['validation'])->toEqual(['min' => 1950, 'max' => 'current_year+1']);
});

it('says not_found for a category that does not exist or is not open', function (string $slug): void {
    $this->getJson("/api/v1/categories/{$slug}/form")->assertNotFound()->assertJsonPath('error.code', 'not_found');
})->with(['no-such-category', 'services', 'jobs']);

it('lists districts, then the towns of a district, sorted in the reader\'s language', function (): void {
    $districts = $this->getJson('/api/v1/locations', ['X-Locale' => 'en'])->assertOk()->json('data');
    expect($districts)->toHaveCount(25)
        ->and(array_column($districts, 'name'))->toBe(collect($districts)->pluck('name')->sort()->values()->all())
        ->and(collect($districts)->pluck('level')->unique()->all())->toBe(['district']);

    $towns = collect($this->getJson('/api/v1/locations?parent=colombo', ['X-Locale' => 'si'])->assertOk()->json('data'));
    expect($towns->firstWhere('slug', 'colombo-5'))->toBe(['slug' => 'colombo-5', 'level' => 'city', 'name' => 'කොළඹ 5']);
});

it('says not_found for an unknown parent place', function (): void {
    $this->getJson('/api/v1/locations?parent=atlantis')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('checks an ad\'s values with the rules ads are saved with, and reports every problem at once', function (): void {
    $response = $this->postJson('/api/v1/categories/cars/form/check', [
        'ad_type' => 'sell',
        'values' => ['condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'honda_fit', 'mileage_km' => '1,25,000'],
    ], ['X-Locale' => 'ta'])->assertOk();

    expect($response->json('data.valid'))->toBeFalse()
        ->and($response->json('data.values'))->toBe(['condition' => 'used', 'vehicle_brand' => 'toyota', 'mileage_km' => 125000])
        ->and($response->json('data.codes.vehicle_model'))->toBe('wrong_parent')
        ->and($response->json('data.codes.year_made'))->toBe('required')
        ->and($response->json('data.errors.year_made'))->toBe('உற்பத்தி ஆண்டு தேவை.')
        ->and($response->json('data.required'))->toContain('vehicle_model')
        ->and($response->json('data.visible'))->not->toContain('battery_kwh');
});

it('says what is wrong with the request itself in the ApiError format', function (): void {
    $this->postJson('/api/v1/categories/cars/form/check', ['ad_type' => 'rent', 'values' => []])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['fields' => ['ad_type']]]);
    $this->postJson('/api/v1/categories/cars/form/check', ['ad_type' => 'sell'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['values']]]);
    $this->postJson('/api/v1/categories/jobs/form/check', ['ad_type' => 'sell', 'values' => []])->assertNotFound();
});
