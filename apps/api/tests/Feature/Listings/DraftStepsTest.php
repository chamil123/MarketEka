<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Models\ListingDraft;

/**
 * Steps 3 and 4 of posting (K-2-06, K-2-07; 09 §5.5): the details, checked with the rules the ad is
 * saved with (07 §5), and the place and contact, with the seller's own verified numbers only (BR5).
 */
beforeEach(function (): void {
    signInMemberByCode()->assertOk();
    $this->draft = test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');
});

it('saves the details, reading the price as typed, and moves to step 4', function (): void {
    saveDraft($this->draft, ['details' => carDetails()])->assertOk()
        ->assertJsonPath('data.step', 4)
        ->assertJsonPath('data.details', [
            'title' => 'Toyota Axio 2017, one owner',
            'description' => 'Well kept, full service record at the agent. Leasing cleared.',
            'price' => ['amount_minor' => 485_000_000, 'currency' => 'LKR', 'period' => null],
            'price_confirmed' => false,
            'negotiable' => true,
        ])
        ->assertJsonPath('data.values.4', ['key' => 'year_made', 'field' => 'Year of manufacture', 'value' => 2017, 'label' => '2017'])
        ->assertJsonFragment(['key' => 'registered_owner', 'label' => 'Yes'])
        ->assertJsonFragment(['key' => 'mileage_km', 'label' => '85,000 km']);
});

it('names every field to fix, and saves nothing', function (): void {
    saveDraft($this->draft, ['details' => carDetails([
        'values' => [...CAR_VALUES, 'mileage_km' => -5, 'vehicle_model' => 'nissan_leaf'],
        'title' => 'Axio',
        'description' => 'Call me on 077 123 4567 for details please, thank you.',
        'price' => 'call for price',
    ])])->assertUnprocessable()
        ->assertJsonPath('error.fields', fieldError('details.title', 'Write a title of 8 to 80 characters.'))
        ->assertJsonPath('error.fields', fieldError('details.description', 'Remove phone numbers, email addresses and links: buyers reach you by chat and the numbers you choose below.'))
        ->assertJsonPath('error.fields', fieldError('details.price', 'Write the price as a number, such as 4850000 or 48.5 lakhs.'))
        ->assertJsonStructure(['error' => ['fields' => ['details.values.mileage_km', 'details.values.vehicle_model']]]);

    expect(ListingDraft::query()->sole()->step)->toBe(2);
});

it('asks to confirm a price outside the category\'s usual range, in the reader\'s language', function (): void {
    saveDraft($this->draft, ['details' => carDetails(['price' => '1000'])])->assertUnprocessable()
        ->assertJsonPath('error.fields', fieldError('details.price_confirmed', fn (string $m) => str_starts_with($m, 'This price is unusual here (usually Rs. ')));
    $this->withHeaders(fromWebsite(['X-Locale' => 'si']))->patchJson("/api/v1/posting/drafts/{$this->draft}", ['details' => carDetails(['price' => '1000'])])
        ->assertJsonPath('error.fields', fieldError('details.price_confirmed', fn (string $m) => str_contains($m, 'රු. ')));

    saveDraft($this->draft, ['details' => carDetails(['price' => '1000', 'price_confirmed' => true])])->assertOk()
        ->assertJsonPath('data.details.price.amount_minor', 100_000);
});

it('lets a wanted ad leave the price out, but not an ad for sale', function (): void {
    saveDraft($this->draft, ['details' => carDetails(['price' => ''])])->assertUnprocessable()->assertJsonPath('error.fields', fieldError('details.price', 'Enter the price.'));

    $wanted = $this->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'wanted'])->json('data.id');
    saveDraft($wanted, ['details' => carDetails(['price' => null, 'values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio']])])
        ->assertOk()->assertJsonPath('data.details.price', null);
});

it('saves the place and the seller\'s own numbers, with chat always on', function (): void {
    saveDraft($this->draft, [
        'place' => ['district' => 'colombo', 'city' => 'angulana'],
        'contact' => ['phones' => ['077 123 4567'], 'whatsapp' => true],
    ])->assertOk()
        ->assertJsonPath('data.step', 5)
        ->assertJsonPath('data.place.district', ['slug' => 'colombo', 'name' => 'Colombo'])
        ->assertJsonPath('data.place.city.slug', 'angulana')
        ->assertJsonPath('data.contact', ['chat' => true, 'phones' => ['077 123 4567'], 'whatsapp' => true]);

    expect(ListingDraft::query()->sole()->payload['contact']['phone_ids'] ?? [])->toBe([User::query()->sole()->primary_phone_id]);
});

it('refuses another person\'s number, a town of another district, and WhatsApp without a number', function (): void {
    saveDraft($this->draft, [
        'place' => ['district' => 'colombo', 'city' => 'nugegoda-in-kandy'],
        'contact' => ['phones' => ['077 999 9999'], 'whatsapp' => false],
    ])->assertUnprocessable()
        ->assertJsonPath('error.fields', fieldError('place.city', 'Choose a town from the list.'))
        ->assertJsonPath('error.fields', fieldError('contact.phones.0', 'This number is not one of your verified numbers. Add it first.'));

    saveDraft($this->draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => [], 'whatsapp' => true]])
        ->assertUnprocessable()->assertJsonPath('error.fields', fieldError('contact.whatsapp', 'Choose a number for WhatsApp.'));

    // Chat alone is enough.
    saveDraft($this->draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => [], 'whatsapp' => false]])
        ->assertOk()->assertJsonPath('data.contact.phones', []);
});

it('keeps each member\'s drafts to themselves', function (): void {
    $this->travel(31)->seconds();
    signInMemberByCode('+94771111111')->assertOk();
    $this->app['auth']->forgetGuards();

    saveDraft($this->draft, ['details' => carDetails()])->assertNotFound();
});
