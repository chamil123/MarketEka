<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Models\Sanction;
use App\Shared\Audit\AuditEntry;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The member screens (K-2-21, ADM-03): find a member by phone, email, name or id; open one, which
 * is audited; warn, suspend, ban, lift and sign out, each with the permission 08 §10 gives and a
 * reason. No screen changes what a member wrote.
 */
beforeEach(function (): void {
    $this->member = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Kasun Silva', 'email' => 'kasun@example.com']);
    // A number they released is still found, so a scammer who changed numbers is too.
    UserPhone::query()->create(['user_id' => $this->member->id, 'e164' => '+94719876543', 'verified_at' => now()->subYear(), 'released_at' => now()->subMonth()]);
    Listing::factory()->create(['user_id' => $this->member->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(30)]);
    User::factory()->withPhone('+94761112222')->create(['display_name' => 'Nimal Perera']);
    $this->url = "/staff/members/{$this->member->public_id}";
});

it('finds a member by a phone number however it is written, by name or email, and by status', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));

    foreach (['077 123 4567', '+94 77 123 4567', '0719876543', 'Kasun', 'kasun@example'] as $search) {
        $this->get('/staff/members?search='.urlencode($search))->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('members/Index')
            ->where('members.total', 1)
            ->where('members.rows.0.name', 'Kasun Silva')
            ->where('members.rows.0.phone', '077 123 4567'));
    }
    $this->get('/staff/members?filter[status]=suspended')->assertInertia(fn (Page $page) => $page->where('members.total', 0));
});

it('opens a member with their numbers, ads, strikes and sanctions, and records that it was opened', function (): void {
    $support = signInAsStaff(staffMember(StaffRole::Support));

    $this->get($this->url)->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('members/Show')
        ->where('member.name', 'Kasun Silva')
        ->where('member.phones', [
            ['number' => '077 123 4567', 'verified' => true, 'primary' => true, 'released' => false],
            ['number' => '071 987 6543', 'verified' => true, 'primary' => false, 'released' => true],
        ])
        ->where('ads', ['live' => 1])
        ->where('strikes.count', 0)
        ->where('sanctions', [])
        // Support may look and sign a member out; not warn, suspend or ban (08 §10).
        ->where('can', ['warn' => false, 'suspend' => false, 'ban' => false, 'end_sessions' => true]));

    expect(AuditEntry::query()->where('action', 'identity.member.viewed')->where('actor_id', $support->id)->where('subject_id', (string) $this->member->id)->exists())->toBeTrue();
});

it('lets a moderator suspend with a rule and a reason, but not ban', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->post("{$this->url}/suspend", ['rule_code' => 'F01', 'reason' => 'short', 'days' => '7'])->assertRedirect();
    expect(staffErrorsOn($this->url))->toHaveKey('reason');

    $this->post("{$this->url}/suspend", ['rule_code' => 'F01', 'reason' => 'Asked a buyer for an advance before the viewing.', 'days' => '7'])->assertRedirect($this->url);
    expect(flashedOn($this->url))->toBe(['tone' => 'success', 'message' => 'Member suspended.'])
        ->and($this->member->refresh()->status->value)->toBe('suspended')
        ->and(Sanction::query()->sole()->ends_at?->toDateString())->toBe(now()->addDays(7)->toDateString());

    $this->post("{$this->url}/ban", ['rule_code' => 'A03', 'reason' => 'Second account after a ban.'])->assertForbidden();
});

it('lets an administrator ban, and only someone who may ban lift a ban', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->post("{$this->url}/ban", ['rule_code' => 'A03', 'reason' => 'Opened this account after the ban of another.'])->assertRedirect($this->url);
    $ban = Sanction::query()->sole();
    expect($this->member->refresh()->status->value)->toBe('banned');

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get($this->url)->assertInertia(fn (Page $page) => $page->where('sanctions.0.type', 'ban')->where('sanctions.0.can_lift', false));
    $this->post("{$this->url}/sanctions/{$ban->id}/lift", ['reason' => 'It was another person.'])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->post("{$this->url}/sanctions/{$ban->id}/lift", ['reason' => 'It was another person, checked by phone.'])->assertRedirect($this->url);
    expect($this->member->refresh()->status->value)->toBe('active');
});

it('lets support sign a member out of every device, with a reason', function (): void {
    MemberSession::query()->create(['user_id' => $this->member->id, 'kind' => 'web', 'device_label' => 'Chrome · Android', 'created_at' => now(), 'last_active_at' => now()]);
    signInAsStaff(staffMember(StaffRole::Support));

    $this->post("{$this->url}/sessions/end", ['reason' => 'Phone stolen, the member called support.'])->assertRedirect($this->url);

    expect(MemberSession::query()->where('user_id', $this->member->id)->whereNull('revoked_at')->count())->toBe(0)
        ->and(AuditEntry::query()->where('action', 'identity.member.sessions_ended')->exists())->toBeTrue();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("{$this->url}/sessions/end", ['reason' => 'Trying without the permission.'])->assertForbidden();
});

it('releases a number that changed hands, with a reason: it leaves the account and its ads, and the member is told', function (): void {
    $phone = UserPhone::query()->where('e164', '+94771234567')->sole();
    $ad = Listing::query()->where('user_id', $this->member->id)->sole();
    $ad->forceFill(['contact_phone_ids' => [$phone->id], 'allow_whatsapp' => true])->save();
    $this->member->forceFill(['email_verified_at' => now()])->save();
    $support = signInAsStaff(staffMember(StaffRole::Support));
    $this->get($this->url)->assertInertia(fn (Page $page) => $page->where('urls.release_phone', "{$this->url}/phones/release"));

    $this->from($this->url)->post("{$this->url}/phones/release", ['phone' => '077 123 4567', 'reason' => 'Short'])->assertRedirect($this->url);
    expect(staffErrorsOn($this->url))->toHaveKey('reason')
        ->and($phone->refresh()->released_at)->toBeNull();

    $this->post("{$this->url}/phones/release", ['phone' => '077 123 4567', 'reason' => 'The new holder of the number called support with proof.'])->assertRedirect($this->url);

    expect($phone->refresh()->released_at)->not->toBeNull()
        ->and($this->member->refresh()->primary_phone_id)->toBeNull()
        ->and($ad->refresh()->contact_phone_ids)->toBe([])
        ->and($ad->allow_whatsapp)->toBeFalse();
    $audit = AuditEntry::query()->where('action', 'identity.phone.released')->sole();
    expect($audit->actor_id)->toBe($support->id)
        ->and($audit->reason)->toBe('The new holder of the number called support with proof.')
        ->and($audit->after)->toEqual(['phone' => '077 *** 4567']);
    $told = collect(ArrayDriver::$sent)->filter(fn (array $sent): bool => str_contains($sent['text'], 'someone else uses it now'));
    expect($told->pluck('destination')->all())->toBe(['+94771234567', 'kasun@example.com']);

    // A number no longer on the account: said on the page.
    $this->from($this->url)->post("{$this->url}/phones/release", ['phone' => '071 987 6543', 'reason' => 'Released already, trying again.'])->assertRedirect($this->url);
    expect(staffErrorsOn($this->url))->toHaveKey('phone');

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("{$this->url}/phones/release", ['phone' => '077 123 4567', 'reason' => 'Trying without the permission.'])->assertForbidden();
});

it('shows the seller\'s strikes on the console, with a link to the member', function (): void {
    $ad = sentForReview($this->member, ['title' => 'Copy watch']);
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get("/staff/moderation/{$ad->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('ad.seller.strikes', 0)
        // K-7-10: the seller's risk score beside the ad, with the lines that made it: a new
        // account (15), and this ad, which the risk rules held for "copy watch" (5).
        ->where('ad.seller.risk.score', 20)
        ->where('ad.seller.risk.band', 'low')
        ->where('ad.seller.risk.lines', [
            ['factor' => 'new_account', 'text' => 'A new account (days since it was opened: 0)', 'points' => 15],
            ['factor' => 'ads_held', 'text' => 'Their ads the risk rules held in the last 30 days: 1', 'points' => 5],
        ])
        ->where('ad.seller.member_url', $this->url));
});

it('shows a member\'s risk score with every line that made it, in the staff member\'s language (K-7-10)', function (): void {
    $moderator = staffMember(StaffRole::Moderator);
    app(Sanctions::class)->warn($this->member->id, $moderator->id, 'F01', 'Asked a buyer for an advance before viewing.');
    app(Sanctions::class)->suspend($this->member->id, $moderator->id, 'F01', 'Asked three buyers for an advance before viewing.', 7);
    $staff = signInAsStaff(staffMember(StaffRole::Support));

    $this->get($this->url)->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('risk', [
            'score' => 40,
            'band' => 'medium',
            'lines' => [
                ['factor' => 'new_account', 'text' => 'A new account (days since it was opened: 0)', 'points' => 15],
                ['factor' => 'sanctions', 'text' => 'Suspensions, blocks on new ads and bans in the last 365 days: 1', 'points' => 20],
                ['factor' => 'warnings', 'text' => 'Warnings in the last 365 days: 1', 'points' => 5],
            ],
        ]));

    foreach (['si' => 'Sinhala', 'ta' => 'Tamil'] as $locale => $script) {
        $staff->update(['locale' => $locale]);
        $this->get($this->url)->assertInertia(fn (Page $page) => $page
            ->where('risk.lines.1.text', fn (string $text) => preg_match("/\\p{{$script}}/u", $text) === 1 && str_contains($text, '365'))
            ->where('t.members.risk.title', fn (string $title) => preg_match("/\\p{{$script}}/u", $title) === 1)
            ->where('t.members.risk.bands.medium', fn (string $band) => preg_match("/\\p{{$script}}/u", $band) === 1));
    }
});
