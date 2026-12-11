<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Messaging\Models\ContactReveal;
use App\Shared\Security\BotCheck;
use App\Shared\Security\NoBotCheck;
use Illuminate\Testing\TestResponse;

/**
 * Showing a seller's number (K-4-03, FR-M2; 12 §1.5): one tap, a bot check for guests, 5 an hour
 * for guests and 30 a day for members, logged without the viewer's address, and the same ad again
 * within a day for free.
 */
function liveAdOf(User $seller, array $state = []): Listing
{
    $phone = UserPhone::query()->where('user_id', $seller->id)->value('id');

    return Listing::factory()->create([
        'user_id' => $seller->id,
        'status' => ListingStatus::Live,
        'contact_phone_ids' => [$phone],
        'allow_whatsapp' => true,
        'published_at' => now(),
        'expires_at' => now()->addDays(60),
        ...$state,
    ]);
}

function reveal(Listing $ad, string $kind = 'phone', array $extra = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/ads/{$ad->public_id}/contact", ['kind' => $kind, ...$extra]);
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create();
    $this->ad = liveAdOf($this->seller);
});

it('shows a guest the seller number after one tap, and logs it without the address', function (): void {
    reveal($this->ad)->assertOk()
        ->assertJsonPath('data.phones', [['number' => '077 123 4567', 'e164' => '+94771234567']])
        ->assertJsonPath('data.whatsapp', null);

    $row = ContactReveal::query()->sole();
    expect($row->listing_id)->toBe($this->ad->id)
        ->and($row->viewer_user_id)->toBeNull()
        ->and($row->kind)->toBe('phone')
        ->and($row->ip_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($row->ip_hash)->not->toBe('127.0.0.1');
});

/** The message a WhatsApp link opens with, as WhatsApp reads it. */
function whatsappText(string $link): string
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    return (string) $query['text'];
}

it('opens WhatsApp only where the seller welcomes it', function (): void {
    $link = reveal($this->ad, 'whatsapp')->assertOk()->assertJsonPath('data.phones', [])->json('data.whatsapp');
    expect($link)->toStartWith('https://wa.me/94771234567?text=');

    $noWhatsapp = liveAdOf($this->seller, ['allow_whatsapp' => false, 'title' => 'Honda Fit 2014']);
    reveal($noWhatsapp, 'whatsapp')->assertNotFound()->assertJsonPath('error.code', 'no_phone');
    $chatOnly = liveAdOf($this->seller, ['contact_phone_ids' => [], 'title' => 'Honda Grace 2015']);
    reveal($chatOnly)->assertNotFound()->assertJsonPath('error.message', 'This seller takes messages in chat only.');
});

it('opens WhatsApp with a message naming the ad, in the language of the buyer, and no link in it (K-4-04)', function (): void {
    $ad = liveAdOf($this->seller, ['title' => 'Toyota Axio 2017 & extras, 100% "original"']);
    $open = static fn (string $locale): string => test()->withHeaders([...fromWebsite(), 'X-Locale' => $locale])
        ->postJson("/api/v1/ads/{$ad->public_id}/contact", ['kind' => 'whatsapp'])->assertOk()->json('data.whatsapp');

    $english = $open('en');
    // Every character of the title is escaped, so the link stays whole.
    expect($english)->toMatch('/^https:\/\/wa\.me\/94771234567\?text=[A-Za-z0-9%._~-]+$/')
        ->and(whatsappText($english))->toBe('Hello, I saw your ad on Marketeka: “Toyota Axio 2017 & extras, 100% "original"”. Is it still available?');

    expect(whatsappText($open('si')))->toBe('ආයුබෝවන්, මම මාකටේකාහි ඔබගේ දැන්වීම දුටුවෙමි: “Toyota Axio 2017 & extras, 100% "original"”. මෙය තවමත් තිබේද?')
        ->and(whatsappText($open('ta')))->toContain('மார்க்கெட்டேகாவில்')->toContain('Toyota Axio 2017');

    // The ad is named, never linked (D21): a link in a message is what we teach members to doubt.
    foreach (['en', 'si', 'ta'] as $locale) {
        expect(whatsappText($open($locale)))->not->toContain('http')->not->toContain($ad->public_id);
    }
});

it('lets a guest see 5 numbers an hour, and the same ad again for free', function (): void {
    foreach (range(1, 6) as $ignored) {
        reveal($this->ad)->assertOk();
    }
    expect(ContactReveal::query()->count())->toBe(1);

    foreach (range(1, 4) as $i) {
        reveal(liveAdOf($this->seller, ['title' => "Car number {$i}"]))->assertOk();
    }
    reveal(liveAdOf($this->seller, ['title' => 'One car too many']))->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');

    $this->travel(61)->minutes();
    reveal(liveAdOf($this->seller, ['title' => 'An hour later']))->assertOk();
});

it('asks a guest to prove they are not a robot, but not a member', function (): void {
    app()->instance(BotCheck::class, new class implements BotCheck
    {
        public function passes(?string $token, ?string $ip): bool
        {
            return $token === 'human';
        }
    });

    reveal($this->ad)->assertUnprocessable()->assertJsonPath('error.code', 'bot_check_failed');
    expect(ContactReveal::query()->count())->toBe(0);
    reveal($this->ad, extra: ['bot_token' => 'human'])->assertOk();

    // Signing in has its own check; let it through here.
    app()->instance(BotCheck::class, new NoBotCheck);
    signInMemberByCode('+94770000001')->assertOk();
    reveal(liveAdOf($this->seller, ['title' => 'Seen by a member']))->assertOk();
    expect(ContactReveal::query()->whereNotNull('viewer_user_id')->count())->toBe(1);
});

it('treats a suspended member\'s open session as a guest: the bot check applies', function (): void {
    signInMemberByCode('+94770000001')->assertOk();
    UserPhone::query()->where('e164', '+94770000001')->sole()->user()->update(['status' => MemberStatus::Suspended]);
    app()->instance(BotCheck::class, new class implements BotCheck
    {
        public function passes(?string $token, ?string $ip): bool
        {
            return $token === 'human';
        }
    });

    reveal($this->ad)->assertUnprocessable()->assertJsonPath('error.code', 'bot_check_failed');
    reveal($this->ad, extra: ['bot_token' => 'human'])->assertOk();
    expect(ContactReveal::query()->whereNotNull('viewer_user_id')->count())->toBe(0);
});

it('counts a member by their account, up to the daily limit', function (): void {
    config(['limits.limits.phone_reveal' => [['max' => 2, 'per' => 86_400, 'by' => 'user']]]);
    signInMemberByCode('+94770000001')->assertOk();

    reveal($this->ad)->assertOk();
    reveal(liveAdOf($this->seller, ['title' => 'Second car']))->assertOk();
    reveal(liveAdOf($this->seller, ['title' => 'Third car']))->assertStatus(429);
    // The first ad again: already seen today.
    reveal($this->ad)->assertOk();
});

it('shows a seller their own number without counting it', function (): void {
    signInMemberByCode('+94771111111')->assertOk();
    $own = liveAdOf(User::query()->where('id', UserPhone::query()->where('e164', '+94771111111')->value('user_id'))->firstOrFail());

    reveal($own)->assertOk()->assertJsonPath('data.phones.0.number', '077 111 1111');
    expect(ContactReveal::query()->count())->toBe(0);
});

it('shows no number for an ad that is not live', function (): void {
    $this->ad->update(['status' => ListingStatus::PendingReview]);
    reveal($this->ad)->assertNotFound()->assertJsonPath('error.code', 'not_found');

    $this->ad->update(['status' => ListingStatus::Sold]);
    reveal($this->ad)->assertNotFound();
});

it('does not show a number the seller no longer holds', function (): void {
    UserPhone::query()->where('user_id', $this->seller->id)->update(['released_at' => now()]);

    reveal($this->ad)->assertNotFound()->assertJsonPath('error.code', 'no_phone');
});

it('forgets reveals after 12 months', function (): void {
    reveal($this->ad)->assertOk();
    $this->travel(13)->months();
    $this->artisan('retention:run')->assertSuccessful();

    expect(ContactReveal::query()->count())->toBe(0);
});
