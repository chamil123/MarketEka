<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Models\ListingDraft;
use Illuminate\Testing\TestResponse;

/**
 * A draft saves what is typed as it is typed (K-2-09, LST-03, FR-L4): kept without checking it
 * against the form, given back with the draft so another device carries on from it, and cleared
 * when the step itself is saved.
 */
beforeEach(function (): void {
    signInMemberByCode()->assertOk();
    $this->draft = test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');
});

/** @param array<string, mixed> $data */
function saveProgress(string $draft, string $step, array $data): TestResponse
{
    return test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$draft}/progress", ['step' => $step, 'data' => $data]);
}

it('keeps half-typed details as typed, without checking them, and gives them back with the draft', function (): void {
    saveProgress($this->draft, 'details', [
        'values' => ['vehicle_brand' => 'toyota', 'mileage_km' => '85,0', 'condition' => null],
        'title' => "  Toyota Axio\u{00A0}2017 ",
        'description' => "Well kept.\n\nFull service record",
        'price' => '48.5 lak',
        'negotiable' => true,
        'unknown' => 'dropped',
    ])->assertOk()
        ->assertJsonPath('data.step', 2)
        ->assertJsonPath('data.details', null)
        ->assertJsonPath('data.progress.step', 'details')
        ->assertJsonPath('data.progress.data.values', ['vehicle_brand' => 'toyota', 'mileage_km' => '85,0', 'condition' => null])
        ->assertJsonPath('data.progress.data.title', 'Toyota Axio 2017')
        ->assertJsonPath('data.progress.data.description', "Well kept.\n\nFull service record")
        ->assertJsonPath('data.progress.data.price', '48.5 lak')
        ->assertJsonPath('data.progress.data.negotiable', true)
        ->assertJsonMissingPath('data.progress.data.unknown');

    // Another device opens the draft and carries on from it.
    $this->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$this->draft}")->assertOk()
        ->assertJsonPath('data.progress.data.title', 'Toyota Axio 2017');
});

it('keeps the place step\'s typing too', function (): void {
    saveProgress($this->draft, 'place', ['district' => 'colombo', 'city' => null, 'phones' => ['077 123 4567'], 'whatsapp' => true])->assertOk()
        ->assertJsonPath('data.progress', fn (array $progress): bool => $progress['step'] === 'place' && $progress['data'] === ['district' => 'colombo', 'city' => null, 'phones' => ['077 123 4567'], 'whatsapp' => true]);
});

it('clears the typing once the step is saved for real', function (): void {
    saveProgress($this->draft, 'details', ['title' => 'Toyota Axio'])->assertOk();
    saveDraft($this->draft, ['details' => carDetails()])->assertOk()
        ->assertJsonPath('data.step', 4)
        ->assertJsonPath('data.progress', null);

    // A failed save keeps it: nothing typed is lost to a mistake.
    saveProgress($this->draft, 'details', ['title' => 'Axio']);
    saveDraft($this->draft, ['details' => carDetails(['title' => 'Axio'])])->assertUnprocessable();
    expect(ListingDraft::query()->sole()->payload['progress']['data']['title'] ?? null)->toBe('Axio');
});

it('refuses what the step\'s form could not hold', function (array $body): void {
    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$this->draft}/progress", $body)->assertUnprocessable();
})->with([
    'an unknown step' => [['step' => 'photos', 'data' => []]],
    'no data' => [['step' => 'details']],
    'a field key that is not one' => [['step' => 'details', 'data' => ['values' => ['<script>' => 'x']]]],
    'a value of nested objects' => [['step' => 'details', 'data' => ['values' => ['mileage_km' => ['a' => ['b' => 1]]]]]],
    'a title too long' => [['step' => 'details', 'data' => ['title' => str_repeat('a', 501)]]],
    'too many numbers' => [['step' => 'place', 'data' => ['phones' => array_fill(0, 9, '0771234567')]]],
]);

it('keeps a member to their own drafts', function (): void {
    $theirs = ListingDraft::query()->sole();
    $other = User::factory()->withPhone('+94779999999')->create();
    $this->actingAs($other);

    saveProgress($theirs->public_id, 'details', ['title' => 'Mine now'])->assertNotFound();
    expect(ListingDraft::query()->sole()->payload)->not->toHaveKey('progress');
});
