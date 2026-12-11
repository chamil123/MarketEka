<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditEntry;

/**
 * A member's profile (K-1-13, ACC-04): the name others see, their language and their district.
 * A name is a name: no phone number, email address or link hidden in it.
 */
beforeEach(function (): void {
    signInMemberByCode()->assertOk();
});

it('changes the name, the language and the district, and returns the whole account', function (): void {
    $this->withHeaders(fromWebsite(['X-Locale' => 'si']))
        ->patchJson('/api/v1/me', ['display_name' => '  නිමාලි   පෙරේරා ', 'locale' => 'si', 'district' => 'colombo'])
        ->assertOk()
        ->assertJsonPath('data.display_name', 'නිමාලි පෙරේරා')
        ->assertJsonPath('data.locale', 'si')
        ->assertJsonPath('data.district', ['slug' => 'colombo', 'name' => 'කොළඹ'])
        ->assertJsonPath('data.phone', '077 123 4567');

    $user = User::query()->sole();
    expect($user->display_name_script)->toBe('sinh');

    $entry = AuditEntry::query()->where('action', 'identity.member.profile_updated')->sole();
    expect($entry->before)->toEqual(['display_name' => null, 'locale' => 'en', 'district' => null])
        ->and($entry->after)->toEqual(['display_name' => 'නිමාලි පෙරේරා', 'locale' => 'si', 'district' => 'colombo']);
});

it('changes only what is sent, and removes the name or the district with null', function (): void {
    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['display_name' => 'Nimali', 'district' => 'kandy'])->assertOk();
    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['locale' => 'ta'])->assertOk()
        ->assertJsonPath('data.display_name', 'Nimali')
        ->assertJsonPath('data.district.slug', 'kandy');

    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['display_name' => null, 'district' => null])->assertOk()
        ->assertJsonPath('data.display_name', null)
        ->assertJsonPath('data.district', null)
        ->assertJsonPath('data.locale', 'ta');
});

it('refuses names that are not names, and says what to do', function (string $name, string $message): void {
    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['display_name' => $name])
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.display_name.0', $message);
})->with([
    ['N', 'Use 2 to 40 letters for your name.'],
    [str_repeat('න', 41), 'Use 2 to 40 letters for your name.'],
    ['12 34', 'A name needs letters.'],
    ['Call 077 123 4567', 'A name cannot contain a phone number, an email address or a link.'],
    ['nimali@example.com', 'A name cannot contain a phone number, an email address or a link.'],
    ['cars.lk', 'A name cannot contain a phone number, an email address or a link.'],
]);

it('accepts only a district of the list', function (): void {
    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['district' => 'atlantis'])
        ->assertUnprocessable()->assertJsonPath('error.fields.district.0', 'Choose a district from the list.');
    // A town is not a district.
    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['district' => 'nugegoda'])->assertUnprocessable();
});

it('limits changes per day', function (): void {
    foreach (range(1, 20) as $i) {
        $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['display_name' => "Nimali {$i}"])->assertOk();
    }

    $this->withHeaders(fromWebsite())->patchJson('/api/v1/me', ['display_name' => 'Nimali'])->assertStatus(429);
});

it('is for signed-in members only', function (): void {
    auth()->guard('web')->logout();

    $this->patchJson('/api/v1/me', ['display_name' => 'Nimali'])->assertUnauthorized();
});
