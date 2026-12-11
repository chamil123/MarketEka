<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/**
 * Taking a way in off an account (security review, 9 Dec 2026; K-1-12): a number, or the email
 * address with the Google sign-in through it. A fresh code first; at least one way in stays; the
 * member is told on what they keep and on what went; a removed number leaves their ads.
 */
function removeNumber(string $phone): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/phones/remove', ['phone' => $phone]);
}

function removeEmail(): TestResponse
{
    return test()->withHeaders(fromWebsite())->deleteJson('/api/v1/me/email');
}

/** A second verified number on the signed-in member's account. */
function secondNumber(string $e164 = '+94715551234'): UserPhone
{
    return UserPhone::query()->create(['user_id' => User::query()->sole()->id, 'e164' => $e164, 'verified_at' => now(), 'verified_via' => 'sms', 'is_primary' => false]);
}

beforeEach(function (): void {
    signInMemberByCode()->assertOk();
    confirmItIsMe();
    ArrayDriver::$sent = [];
});

it('asks for a fresh code first: a stolen session must not take the member\'s own way in off', function (): void {
    secondNumber();
    User::query()->sole()->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now()])->save();
    $this->travel(11)->minutes();

    removeNumber('071 555 1234')->assertForbidden()->assertJsonPath('error.code', 'reverification_required');
    removeEmail()->assertForbidden()->assertJsonPath('error.code', 'reverification_required');
    expect(UserPhone::query()->whereNull('released_at')->count())->toBe(2)
        ->and(User::query()->sole()->email)->toBe('nimal@example.com');
});

it('removes a number, frees it for another account, and tells the member on both numbers and the address', function (): void {
    $second = secondNumber();
    User::query()->sole()->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now()])->save();
    $this->app['auth']->forgetGuards();

    removeNumber('071 555 1234')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', '077 123 4567');

    expect($second->refresh()->released_at)->not->toBeNull()
        ->and(UserPhone::query()->where('active_e164', '+94715551234')->exists())->toBeFalse();
    $audit = AuditEntry::query()->where('action', 'identity.phone.removed')->sole();
    expect($audit->after)->toEqual(['phone' => '071 *** 1234'])
        ->and($audit->actor_id)->toBe(User::query()->sole()->id);

    $told = collect(ArrayDriver::$sent)->filter(fn (array $sent): bool => str_contains($sent['text'], 'was removed'));
    expect($told->pluck('destination')->sort()->values()->all())->toBe(['+94715551234', '+94771234567', 'nimal@example.com'])
        ->and($told->first()['text'])->toContain('071 *** 1234')->not->toContain('555');

    // It cannot sign in to this account any more: the code makes a new one.
    auth()->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->travel(31)->seconds();
    signInMemberByCode('+94715551234')->assertOk()->assertJsonPath('data.new', true);
});

it('moves the main number to another one when the main one is removed', function (): void {
    $second = secondNumber();

    removeNumber('077 123 4567')->assertOk()->assertJsonPath('data.0.number', '071 555 1234')->assertJsonPath('data.0.primary', true);

    expect(User::query()->sole()->primary_phone_id)->toBe($second->id);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.phone', '071 555 1234');
});

it('keeps one way in: the last number goes only when a verified address stays', function (): void {
    removeNumber('077 123 4567')->assertStatus(409)->assertJsonPath('error.code', 'last_sign_in');

    User::query()->sole()->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now()])->save();
    $this->app['auth']->forgetGuards();
    removeNumber('077 123 4567')->assertOk()->assertJsonCount(0, 'data');

    expect(User::query()->sole()->primary_phone_id)->toBeNull();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.phone', null);
});

it('removes only a number on the account', function (): void {
    removeNumber('071 000 0000')->assertNotFound()->assertJsonPath('error.code', 'phone_not_found');
    removeNumber('12345')->assertUnprocessable()->assertJsonPath('error.code', 'invalid_phone');

    $other = User::factory()->withPhone('+94761112222')->create();
    removeNumber('076 111 2222')->assertNotFound();
    expect(UserPhone::query()->where('user_id', $other->id)->whereNull('released_at')->count())->toBe(1);
});

it('takes a removed number off the member\'s ads and drafts, and the WhatsApp button with the last one', function (): void {
    $second = secondNumber();
    $main = User::query()->sole()->primary_phone_id;
    $both = Listing::factory()->create(['user_id' => User::query()->sole()->id, 'status' => ListingStatus::Live, 'contact_phone_ids' => [$main, $second->id], 'allow_whatsapp' => true]);
    $only = Listing::factory()->create(['user_id' => User::query()->sole()->id, 'status' => ListingStatus::Live, 'contact_phone_ids' => [$second->id], 'allow_whatsapp' => true]);
    $draft = newDraft();
    saveDraft($draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => ['071 555 1234'], 'whatsapp' => true]])->assertOk();
    Event::fake([ListingUpdated::class]);

    removeNumber('071 555 1234')->assertOk();

    expect($both->refresh()->contact_phone_ids)->toBe([$main])
        ->and($both->allow_whatsapp)->toBeTrue()
        ->and($only->refresh()->contact_phone_ids)->toBe([])
        ->and($only->allow_whatsapp)->toBeFalse()
        ->and(ListingDraft::query()->where('public_id', $draft)->sole()->payload['contact']['phone_ids'])->toBe([]);
    // The website forgets both pages.
    Event::assertDispatchedTimes(ListingUpdated::class, 2);
});

it('removes the email address with the Google sign-in through it, while a number stays', function (): void {
    $member = User::query()->sole();
    $member->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now()])->save();
    UserIdentity::query()->create(['user_id' => $member->id, 'provider' => 'email', 'provider_uid' => 'nimal@example.com']);
    UserIdentity::query()->create(['user_id' => $member->id, 'provider' => 'google', 'provider_uid' => '1234567890']);
    $this->app['auth']->forgetGuards();

    removeEmail()->assertOk()->assertJsonPath('data.email', null)->assertJsonPath('data.phone', '077 123 4567');

    expect(UserIdentity::query()->where('user_id', $member->id)->whereIn('provider', ['email', 'google'])->exists())->toBeFalse()
        ->and(AuditEntry::query()->where('action', 'identity.email.removed')->exists())->toBeTrue();
    $told = collect(ArrayDriver::$sent)->filter(fn (array $sent): bool => str_contains($sent['text'], 'email address was removed'));
    expect($told->pluck('destination')->all())->toBe(['+94771234567', 'nimal@example.com']);

    removeEmail()->assertNotFound()->assertJsonPath('error.code', 'no_email');
});

it('keeps the address when it is the only way in', function (): void {
    $member = User::query()->sole();
    $member->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now(), 'primary_phone_id' => null])->save();
    UserPhone::query()->update(['released_at' => now(), 'is_primary' => false]);
    $this->app['auth']->forgetGuards();

    removeEmail()->assertStatus(409)->assertJsonPath('error.code', 'last_sign_in');
    expect(User::query()->sole()->email)->toBe('nimal@example.com');
});
