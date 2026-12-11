<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldFilter;
use App\Modules\Catalogue\Contracts\FormCheck;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * The attribute type system and validation engine (K-1-21, 07 §2, §5), on the real seed forms.
 * Nothing here is about a particular category in code: each rule comes from the form's data.
 */
function rulesEngine(): AttributeRules
{
    return app(AttributeRules::class);
}

function formFor(string $slug): CategoryForm
{
    return rulesEngine()->form($slug) ?? throw new RuntimeException("no form {$slug}");
}

/** @param array<string, mixed> $values */
function checkCar(array $values, AdType $type = AdType::Sell, ?Locale $locale = Locale::English): FormCheck
{
    return rulesEngine()->check(formFor('cars'), $type, $values, $locale);
}

/** A complete, valid used car for sale. */
function usedCar(array $changes = []): array
{
    return [
        'condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'body_type' => 'saloon',
        'year_made' => '2015', 'mileage_km' => '85000', 'fuel' => 'petrol', 'engine_cc' => '1500',
        'transmission' => 'automatic', 'registered_owner' => true, ...$changes,
    ];
}

it('accepts a complete ad and stores each value in its type', function (): void {
    $check = checkCar(usedCar([
        'mileage_km' => '1,25,000', 'engine_cc' => ' 1 500 ', 'year_made' => 2015, 'registered_owner' => 'yes',
        'vehicle_features' => ['reverse_camera', 'ac', 'ac'], 'trim' => "  G   Grade\u{200B} ", 'exchange' => '0',
    ]));

    expect($check->passes())->toBeTrue(json_encode($check->errors) ?: '')
        ->and($check->values)->toBe([
            'condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'body_type' => 'saloon',
            'trim' => 'G Grade', 'year_made' => 2015, 'mileage_km' => 125000, 'fuel' => 'petrol', 'transmission' => 'automatic',
            'engine_cc' => 1500, 'registered_owner' => true, 'vehicle_features' => ['ac', 'reverse_camera'], 'exchange' => false,
        ]);
});

it('requires what the ad type needs: a car for sale needs more than a car wanted', function (): void {
    $forSale = checkCar([]);
    $wanted = checkCar([], AdType::Wanted);

    expect($forSale->codes)->toMatchArray(['condition' => 'choose', 'year_made' => 'required', 'mileage_km' => 'required'])
        ->and($forSale->required)->toContain('vehicle_model', 'registered_owner')
        ->and($wanted->required)->toBe(['vehicle_brand'])
        ->and(array_keys($wanted->errors))->toBe(['vehicle_brand']);
});

it('drops a requirement when another field says so (required_unless)', function (): void {
    expect(checkCar(usedCar(['condition' => 'new', 'mileage_km' => null]))->passes())->toBeTrue()
        ->and(checkCar(usedCar(['mileage_km' => null]))->codes)->toBe(['mileage_km' => 'required'])
        ->and(checkCar(usedCar(['fuel' => 'electric', 'engine_cc' => null]))->required)->not->toContain('engine_cc');
});

it('shows a field only when another field has a value that calls for it (visible_when)', function (): void {
    $petrol = checkCar(usedCar(['battery_kwh' => '40']));
    $electric = checkCar(usedCar(['fuel' => 'electric', 'battery_kwh' => '40.55', 'engine_cc' => null]));

    expect($petrol->visible)->not->toContain('battery_kwh')
        ->and($petrol->values)->not->toHaveKey('battery_kwh') // ignored, not an error
        ->and($petrol->passes())->toBeTrue()
        ->and($electric->visible)->toContain('battery_kwh')
        ->and($electric->values['battery_kwh'])->toBe(40.55);
});

it('keeps a model to its brand, and choices to their lists', function (): void {
    $check = checkCar(usedCar(['vehicle_model' => 'honda_fit', 'colour' => 'sky_blue', 'vehicle_features' => ['ac', 'jet_pack']]));

    expect($check->codes)->toBe(['vehicle_model' => 'wrong_parent', 'colour' => 'not_an_option', 'vehicle_features' => 'not_an_option'])
        ->and($check->errors['vehicle_model'])->toBe('Model does not belong to the chosen Brand.')
        // a category's own subset of options: no SUV body for a car
        ->and(checkCar(usedCar(['body_type' => 'suv']))->codes)->toBe(['body_type' => 'not_an_option']);
});

it('checks numbers: whole where whole, in range, years as years', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 00:00:00', 'UTC'));

    expect(checkCar(usedCar(['mileage_km' => '12.5']))->codes)->toBe(['mileage_km' => 'not_whole'])
        ->and(checkCar(usedCar(['mileage_km' => 'about 50k']))->codes)->toBe(['mileage_km' => 'not_a_number'])
        ->and(checkCar(usedCar(['mileage_km' => '2000000']))->errors)->toBe(['mileage_km' => 'Mileage must be at most 1,500,000.'])
        ->and(checkCar(usedCar(['year_made' => '15']))->codes)->toBe(['year_made' => 'not_a_year'])
        ->and(checkCar(usedCar(['year_made' => '1949']))->errors)->toBe(['year_made' => 'Year of manufacture must be at least 1950.'])
        ->and(checkCar(usedCar(['year_made' => '2027']))->passes())->toBeTrue()   // current_year+1
        ->and(checkCar(usedCar(['year_made' => '2028']))->codes)->toBe(['year_made' => 'too_large']);
});

it('reads "this year" in Sri Lanka\'s time, not the server\'s', function (): void {
    // 31 Dec 2026, 20:00 UTC is already 1 Jan 2027 in Colombo: next year's models are 2028.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 20:00:00', 'UTC'));

    expect(checkCar(usedCar(['year_made' => '2028']))->passes())->toBeTrue();
});

it('stores a size in several units in the first unit, and checks the range there', function (): void {
    $land = formFor('land-sale');
    // the other fields a land sale requires, with their first option
    $base = [];
    foreach (['land_type', 'price_basis', 'advertised_by'] as $key) {
        $base[$key] = $land->field($key)?->options[0]->value;
    }

    $acres = rulesEngine()->check($land, AdType::Sell, [...$base, 'land_size' => ['value' => '1.5', 'unit' => 'acre']], Locale::English);
    $perches = rulesEngine()->check($land, AdType::Sell, [...$base, 'land_size' => '20'], Locale::English);

    expect($acres->values['land_size'])->toBe(['value' => 1.5, 'unit' => 'acre', 'base' => 240])
        ->and($perches->values['land_size'])->toBe(['value' => 20, 'unit' => 'perch', 'base' => 20])
        ->and(rulesEngine()->check($land, AdType::Sell, [...$base, 'land_size' => '0.2'])->codes)->toBe(['land_size' => 'too_small'])
        ->and(rulesEngine()->check($land, AdType::Sell, [...$base, 'land_size' => ['value' => 2, 'unit' => 'hectare']])->codes)->toBe(['land_size' => 'bad_unit']);
});

it('checks text, dates, map points and yes-or-no', function (): void {
    expect(checkCar(usedCar(['trim' => str_repeat('x', 41)]))->errors)->toBe(['trim' => 'Trim / edition must be at most 40 characters.'])
        ->and(checkCar(usedCar(['registered_owner' => 'maybe']))->codes)->toBe(['registered_owner' => 'not_yes_no'])
        ->and(checkCar(usedCar(['wheels' => 4]))->errors)->toBe(['wheels' => 'This form has no field wheels.']);

    $rent = formFor('houses-rent');
    expect(rulesEngine()->check($rent, AdType::Rent, ['available_from' => '2026-02-30'])->codes)->toHaveKey('available_from', 'not_a_date')
        ->and(rulesEngine()->check($rent, AdType::Rent, ['available_from' => '2026-03-01'])->values)->toHaveKey('available_from', '2026-03-01');

    $land = formFor('land-sale');
    expect(rulesEngine()->check($land, AdType::Wanted, ['map_pin' => ['lat' => '6.9271', 'lng' => '79.8612']])->values['map_pin'])->toBe(['lat' => 6.9271, 'lng' => 79.8612])
        ->and(rulesEngine()->check($land, AdType::Wanted, ['map_pin' => ['lat' => 'north']])->codes)->toHaveKey('map_pin', 'not_a_point');
});

it('writes its messages in the seller\'s language', function (): void {
    expect(checkCar(usedCar(['vehicle_model' => 'honda_fit']), locale: Locale::Sinhala)->errors['vehicle_model'])->toBe('මාදිලිය තෝරාගත් වෙළඳ නාමය ට අයත් නොවේ.')
        ->and(checkCar([], AdType::Wanted, Locale::Tamil)->errors['vehicle_brand'])->toBe('வர்த்தக நாமம் தேவை: பட்டியலிலிருந்து ஒன்றைத் தேர்ந்தெடுக்கவும்.');
});

it('reads a results page\'s filters from the same definitions, dropping what does not fit', function (): void {
    $filters = rulesEngine()->filters(formFor('cars'), [
        'vehicle_brand' => 'toyota,honda,tesla_x',
        'vehicle_model' => 'toyota_axio,honda_fit,nissan_leaf',
        'year_made_min' => '2020', 'year_made_max' => '2012',
        'mileage_km_max' => '1,00,000',
        'exchange' => '1',
        'fuel' => ['petrol', 'petrol'],
        'trim' => 'G', // not filterable
        'vehicle_features' => 'ac,abs',
    ]);
    $byKey = collect($filters)->keyBy(fn (FieldFilter $f) => $f->key);

    expect($byKey->keys()->all())->toBe(['vehicle_brand', 'vehicle_model', 'year_made', 'mileage_km', 'fuel', 'vehicle_features', 'exchange'])
        ->and($byKey['vehicle_brand']->values)->toBe(['toyota', 'honda'])
        ->and($byKey['vehicle_model']->values)->toBe(['toyota_axio', 'honda_fit'])
        ->and([$byKey['year_made']->min, $byKey['year_made']->max])->toBe([2012, 2020])
        ->and([$byKey['mileage_km']->min, $byKey['mileage_km']->max])->toBe([null, 100000])
        ->and($byKey['fuel']->values)->toBe(['petrol'])
        ->and($byKey['vehicle_features']->kind)->toBe('all')
        ->and($byKey['exchange']->kind)->toBe('is');

    $land = rulesEngine()->filters(formFor('land-sale'), ['land_size_min' => '1', 'land_size_unit' => 'acre']);
    expect($land[0]->min)->toBe(160)
        ->and($land[0]->unit)->toBe('acre')
        // The first unit is the stored one: naming it keeps nothing.
        ->and(rulesEngine()->filters(formFor('land-sale'), ['land_size_min' => '20', 'land_size_unit' => 'perch'])[0]->unit)->toBeNull();
});
