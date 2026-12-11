<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\ReportDesk;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\Sanction;
use Illuminate\Testing\TestResponse;

/**
 * The notification centre (K-2-22, NTF-01, 09 §5.7) and the reminders before an ad ends (K-2-15,
 * FR-L6): members are told what happened to their ads and their account, in their language, with
 * the page to open; by email when they have a verified address; by SMS for critical account
 * notices they could not read on the site. Never their own moves.
 */
function inbox(string $query = '', string $locale = 'en'): TestResponse
{
    return test()->withHeaders(fromWebsite(['X-Locale' => $locale]))->getJson("/api/v1/me/notifications{$query}");
}

function typesOf(User $member): array
{
    return MemberNotification::query()->where('user_id', $member->id)->orderBy('id')->pluck('type')->map(static fn ($t) => $t->value)->all();
}

beforeEach(function (): void {
    signInMemberByCode('+94771234567')->assertOk();
    $this->me = User::query()->orderByDesc('id')->firstOrFail();
    $this->moderator = staffMember(StaffRole::Moderator);
});

it('tells the seller when an ad goes live, in the language they read, with the page to open', function (): void {
    $ad = sentForReview($this->me, ['title' => 'Toyota Axio 2017']);
    app(Moderation::class)->approve($ad->public_id, $this->moderator->id);

    inbox()->assertOk()
        ->assertJsonPath('data.0.type', 'ad_live')
        ->assertJsonPath('data.0.group', 'ads')
        ->assertJsonPath('data.0.title', 'Your ad is live')
        ->assertJsonPath('data.0.text', fn (string $text) => str_starts_with($text, '“Toyota Axio 2017” is on Marketeka until '))
        ->assertJsonPath('data.0.path', "/account/ads/{$ad->public_id}")
        ->assertJsonPath('data.0.read', false);
    inbox(locale: 'si')->assertJsonPath('data.0.title', 'ඔබේ දැන්වීම සජීවී ය');
});

it('tells a return and a removal with the rule, and nothing for the seller\'s own moves', function (): void {
    $returned = sentForReview($this->me, ['title' => 'Honda Fit']);
    app(Moderation::class)->returnToSeller($returned->public_id, $this->moderator->id, 'C04', 'Photo 3 shows a phone number; take it out.');
    $removed = sentForReview($this->me, ['title' => 'Copy watch']);
    app(Moderation::class)->remove($removed->public_id, $this->moderator->id, 'P06', 'Copies of branded goods are not allowed.');
    $live = sentForReview($this->me, ['title' => 'Nissan Leaf']);
    app(Moderation::class)->approve($live->public_id, $this->moderator->id);
    $machine = app(ListingStateMachine::class);
    $machine->pause($live->refresh(), $this->me->id);
    $machine->resume($live->refresh(), $this->me->id);
    $machine->markSold($live->refresh(), $this->me->id);

    expect(typesOf($this->me))->toBe(['ad_returned', 'ad_removed', 'ad_live']);
    inbox()->assertJsonPath('data.2.text', '“Honda Fit” was returned under rule C04, Photos. Open it to see what to change, then send it again.');
});

it('tells an ad back on the site after an appeal, and an appeal that was upheld', function (): void {
    $first = sentForReview($this->me, ['title' => 'First watch']);
    app(Moderation::class)->remove($first->public_id, $this->moderator->id, 'P06', 'Copies of branded goods are not allowed.');
    $second = sentForReview($this->me, ['title' => 'Second watch']);
    app(Moderation::class)->remove($second->public_id, $this->moderator->id, 'P06', 'Copies of branded goods are not allowed.');
    app(Appeals::class)->send($first->public_id, $this->me->id, 'The receipt in photo 2 shows it is original.');
    app(Appeals::class)->send($second->public_id, $this->me->id, 'The receipt in photo 2 shows it is original.');
    [$a, $b] = Appeal::query()->orderBy('id')->get()->all();

    app(Appeals::class)->overturn($a->id, staffMember(StaffRole::Moderator)->id, 'The receipt shows it is original.');
    app(Appeals::class)->uphold($b->id, staffMember(StaffRole::Moderator)->id, 'The logo shows it is a copy.');

    expect(typesOf($this->me))->toBe(['ad_removed', 'ad_removed', 'ad_reinstated', 'appeal_upheld']);
});

it('reminds 5 days and 1 day before an ad ends, once each, and tells when it has ended', function (): void {
    $ad = Listing::factory()->create(['user_id' => $this->me->id, 'title' => 'Teak sofa', 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(10)]);

    $this->travelTo(now()->addDays(5)->addHour());
    $this->artisan('listings:remind')->assertSuccessful();
    $this->artisan('listings:remind')->assertSuccessful();
    expect(typesOf($this->me))->toBe(['ad_ending'])
        ->and($ad->refresh()->reminded_days)->toBe(5);

    $this->travel(4)->days();
    $this->artisan('listings:remind')->assertSuccessful();
    expect(typesOf($this->me))->toBe(['ad_ending', 'ad_ending']);
    inbox()->assertJsonPath('data.0.text', fn (string $text) => str_starts_with($text, '“Teak sofa” ends on '));

    $this->travel(2)->days();
    $this->artisan('listings:expire')->assertSuccessful();
    expect(typesOf($this->me))->toBe(['ad_ending', 'ad_ending', 'ad_ended']);

    // Renewed, its reminders are due again in its new lifetime.
    app(ListingStateMachine::class)->renew($ad->refresh(), $this->me->id);
    expect($ad->refresh()->reminded_days)->toBeNull();
});

it('sends only the 1-day reminder to an ad that is already that close, and none to a held ad', function (): void {
    Listing::factory()->create(['user_id' => $this->me->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addHours(20)]);
    $held = User::factory()->withPhone('+94761112222')->create();
    Listing::factory()->create(['user_id' => $held->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addHours(20), 'held_at' => now()]);

    $this->artisan('listings:remind')->assertSuccessful();

    expect(MemberNotification::query()->where('user_id', $this->me->id)->sole()->data['days'])->toBe(1)
        ->and(typesOf($held))->toBe([]);
});

it('tells a suspension in the notification centre and by SMS, and the account active again', function (): void {
    app(Sanctions::class)->suspend($this->me->id, $this->moderator->id, 'F01', 'Asked a buyer for an advance before viewing.', 7);
    $sms = collect(ArrayDriver::$sent)->where('channel', 'sms')->last();

    expect(typesOf($this->me))->toBe(['account_suspended'])
        ->and($sms['destination'] ?? null)->toBe('+94771234567')
        ->and($sms['text'] ?? '')->toStartWith('Your Marketeka account is suspended until ')
        ->and($sms['text'] ?? '')->toContain('(rule F01)')
        ->and($sms['text'] ?? '')->not->toContain('http');

    app(Sanctions::class)->lift((int) Sanction::query()->sole()->id, $this->moderator->id, 'The buyer withdrew the complaint after a call.');

    expect(typesOf($this->me))->toBe(['account_suspended', 'account_restored'])
        ->and(collect(ArrayDriver::$sent)->where('channel', 'sms')->last()['text'] ?? '')->toBe('Your Marketeka account is active again. You can sign in.');
});

it('tells a warning and a block on new ads, without SMS', function (): void {
    $before = count(collect(ArrayDriver::$sent)->where('channel', 'sms'));
    app(Sanctions::class)->warn($this->me->id, $this->moderator->id, 'A01', 'Rude to a buyer in chat; first time.');
    foreach (range(1, 3) as $ignored) {
        $ad = sentForReview($this->me, ['title' => 'Item '.random_int(1, 1_000_000)]);
        app(Moderation::class)->remove($ad->public_id, $this->moderator->id, 'P06', 'Copies of branded goods are not allowed.');
    }

    expect(typesOf($this->me))->toBe(['account_warned', 'ad_removed', 'ad_removed', 'ad_removed', 'posting_blocked'])
        ->and(count(collect(ArrayDriver::$sent)->where('channel', 'sms')))->toBe($before);
    inbox('?group=account')->assertJsonCount(2, 'data')->assertJsonPath('data.0.type', 'posting_blocked');
});

it('emails members with a verified address, with the link, and no one else', function (): void {
    $this->me->forceFill(['email' => 'kasun@example.com', 'email_verified_at' => now()])->save();
    $unverified = User::factory()->withPhone('+94761112222')->create(['email' => 'nimal@example.com']);

    app(Moderation::class)->approve(sentForReview($this->me, ['title' => 'Toyota Axio'])->public_id, $this->moderator->id);
    app(Moderation::class)->approve(sentForReview($unverified, ['title' => 'Honda Fit'])->public_id, $this->moderator->id);

    $emails = collect(ArrayDriver::$sent)->where('channel', 'email')->values();
    expect($emails)->toHaveCount(1)
        ->and($emails[0]['destination'])->toBe('kasun@example.com')
        ->and($emails[0]['text'])->toStartWith("Your ad is live\n\n“Toyota Axio” is on Marketeka until ")
        ->and($emails[0]['text'])->toContain('http://localhost:3000/en/account/ads/');
});

it('counts unread notifications, and marks them read', function (): void {
    app(Moderation::class)->approve(sentForReview($this->me)->public_id, $this->moderator->id);
    app(Moderation::class)->approve(sentForReview($this->me, ['title' => 'Honda Vezel'])->public_id, $this->moderator->id);
    $other = User::factory()->withPhone('+94761112222')->create();
    app(Moderation::class)->approve(sentForReview($other)->public_id, $this->moderator->id);
    $web = fn (string $method, string $path) => $this->withHeaders(fromWebsite())->json($method, "/api/v1/me/notifications{$path}");

    $web('GET', '/unread')->assertOk()->assertJsonPath('data.count', 2);
    $first = (string) inbox()->json('data.0.id');
    $web('POST', "/{$first}/read")->assertOk()->assertJsonPath('data.read', true);
    $web('GET', '/unread')->assertJsonPath('data.count', 1);
    $web('POST', '/read')->assertOk();
    $web('GET', '/unread')->assertJsonPath('data.count', 0);

    $someoneElses = (string) MemberNotification::query()->where('user_id', $other->id)->value('public_id');
    $web('POST', "/{$someoneElses}/read")->assertNotFound();
    inbox()->assertJsonCount(2, 'data');
});

it('is for signed-in members only', function (): void {
    $this->withHeaders(fromWebsite())->postJson('/api/v1/auth/logout')->assertSuccessful();
    // The test application keeps the signed-in member in memory; a real next request would not.
    $this->app['auth']->forgetGuards();

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications')->assertUnauthorized();
});

it('writes every account SMS within one message in Sinhala and Tamil, with a date', function (): void {
    foreach (['si', 'ta'] as $locale) {
        $member = User::factory()->withPhone('+9476'.random_int(1000000, 9999999))->create(['locale' => $locale]);
        app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'F01', 'Asked a buyer for an advance before viewing.', 30);
        app(Sanctions::class)->ban($member->id, staffMember(StaffRole::Administrator)->id, 'A03', 'Second account after a ban of another.');
        foreach (Sanction::query()->where('user_id', $member->id)->get() as $sanction) {
            app(Sanctions::class)->lift($sanction->id, staffMember(StaffRole::Administrator)->id, 'Checked again: it was another person.');
        }
        app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'F01', 'Asked a buyer for an advance before viewing.', null);

        $texts = collect(ArrayDriver::$sent)->where('destination', $member->phoneNumber()?->e164)->where('channel', 'sms')->pluck('text');
        expect($texts)->toHaveCount(4, $locale);
        foreach ($texts as $text) {
            expect(strlen((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')) / 2)->toBeLessThanOrEqual(70, "{$locale}: {$text}");
        }
    }
});

it('acknowledges a report, then says whether action was taken, never what (K-4-08)', function (): void {
    $seller = User::factory()->withPhone('+94779990001')->create(['display_name' => 'Chathura P.']);
    $ad = chatAd($seller);
    $conversation = startChat($ad, 'Is it still available?')->json('data.id');
    $report = fn (string $target, string $id, string $reason): string => test()->withHeaders(fromWebsite())
        ->postJson('/api/v1/reports', ['target' => $target, 'id' => $id, 'reason' => $reason])->assertCreated()->json('data.id');

    $reference = $report('conversation', $conversation, 'advance_payment');
    inbox()->assertJsonPath('data.0.type', 'report_received')
        ->assertJsonPath('data.0.group', 'account')
        ->assertJsonPath('data.0.title', 'We received your report')
        ->assertJsonPath('data.0.text', "Thank you. Our team will look at it and tell you here what they found. We never tell anyone who reported them. Reference: {$reference}.")
        ->assertJsonPath('data.0.path', "/messages/{$conversation}");

    app(ReportDesk::class)->action($reference, $this->moderator->id, 'F02', 'Asked for an advance in the second message.');
    inbox()->assertJsonPath('data.0.type', 'report_actioned')
        ->assertJsonPath('data.0.title', 'We acted on your report')
        ->assertJsonPath('data.0.text', fn (string $text): bool => str_contains($text, 'took action under our rules') && ! str_contains($text, 'F02') && ! str_contains($text, 'advance'));

    $second = $report('ad', $ad->public_id, 'wrong_details');
    app(ReportDesk::class)->dismiss($second, $this->moderator->id, null);
    inbox(locale: 'si')->assertJsonPath('data.0.type', 'report_dismissed')
        ->assertJsonPath('data.0.title', 'ඔබේ වාර්තාව අපි සලකා බැලුවෙමු')
        ->assertJsonPath('data.0.path', "/ad/{$ad->public_id}");

    // The member reported hears nothing from the report itself.
    expect(array_filter(typesOf($seller), static fn (string $type): bool => str_starts_with($type, 'report_')))->toBe([])
        ->and(array_values(array_filter(typesOf($this->me), static fn (string $type): bool => str_starts_with($type, 'report_'))))->toBe(['report_received', 'report_actioned', 'report_received', 'report_dismissed']);
});

it('deletes notifications after 6 months', function (): void {
    app(Moderation::class)->approve(sentForReview($this->me)->public_id, $this->moderator->id);
    $this->travel(7 * 31)->days();

    $this->artisan('retention:run')->assertSuccessful();

    expect(typesOf($this->me))->toBe([]);
});
