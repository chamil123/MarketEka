<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Listings\Actions\QualityScore;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;

/**
 * The quality score (K-3-08): photos, the share of the category's public fields filled,
 * description length and a stated price, weighted by config/listings.php. The cars form has 19
 * public fields; with a petrol engine 18 apply (the battery is asked only of electric cars).
 */
function carsForm(): CategoryForm
{
    return app(AttributeRules::class)->form('cars') ?? throw new RuntimeException('No cars form');
}

it('gives full marks to a complete ad and none to an empty one', function (): void {
    $everything = [];
    foreach (carsForm()->fields as $field) {
        $everything[$field->key] = 'x';
    }

    expect(QualityScore::of(carsForm(), $everything, 5, str_repeat('a', 300), 100))->toBe(100)
        // More photos and a longer text add nothing past full marks.
        ->and(QualityScore::of(carsForm(), $everything, 10, str_repeat('a', 2000), 100))->toBe(100)
        ->and(QualityScore::of(carsForm(), [], 0, '   ', null))->toBe(0);
});

it('counts the fields that apply to the ad, and leaves out empty values', function (): void {
    // 10 of the 18 fields that apply to a petrol car: 40 + 35 × 10/18 + 15 + 10 = 84.4.
    expect(QualityScore::of(carsForm(), CAR_VALUES, 5, str_repeat('a', 300), 100))->toBe(84)
        // An electric car is asked its battery too: 10 of 19, 83.4.
        ->and(QualityScore::of(carsForm(), [...CAR_VALUES, 'fuel' => 'electric'], 5, str_repeat('a', 300), 100))->toBe(83)
        // An empty text or list is not a value.
        ->and(QualityScore::of(carsForm(), [...CAR_VALUES, 'colour' => '', 'vehicle_features' => []], 5, str_repeat('a', 300), 100))->toBe(84);
});

it('gives photos, description and price their share', function (): void {
    $form = null; // no form: the fields count as complete (35)

    expect(QualityScore::of($form, [], 0, '', null))->toBe(35)
        ->and(QualityScore::of($form, [], 2, '', null))->toBe(35 + 16)       // 40 × 2/5
        ->and(QualityScore::of($form, [], 0, str_repeat('අ', 150), null))->toBe(35 + 8) // 15 × 150/300, in letters, not bytes
        ->and(QualityScore::of($form, [], 0, '', 0))->toBe(35 + 10);          // a price of 0 is stated
});

it('takes its weights from configuration', function (): void {
    config(['listings.quality' => ['photos' => 50, 'photos_full' => 2, 'fields' => 50, 'description' => 0, 'description_full' => 300, 'price' => 0]]);

    expect(QualityScore::of(null, [], 1, str_repeat('a', 300), 100))->toBe(75);
});

it('works the score out again for every ad, and says when the index must be rebuilt', function (): void {
    $ad = Listing::factory()->create(['status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60), 'media_count' => 5, 'quality_score' => null]);
    $draft = Listing::factory()->create(['quality_score' => 3]);

    $this->artisan('listings:quality')->expectsOutputToContain('2 of 2 ads changed')->expectsOutputToContain('search:rebuild')->assertSuccessful();

    expect($ad->refresh()->quality_score)->toBe(QualityScore::of(carsForm(), $ad->attribute_values, 5, $ad->description, $ad->price_minor))
        ->and($draft->refresh()->quality_score)->toBeGreaterThan(3);

    $this->artisan('listings:quality')->expectsOutputToContain('0 of 2 ads changed')->doesntExpectOutputToContain('search:rebuild')->assertSuccessful();
});
