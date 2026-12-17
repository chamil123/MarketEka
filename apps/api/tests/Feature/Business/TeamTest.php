<?php

declare(strict_types=1);

use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Actions\BusinessRetention;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserVerification;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Actions\NoticeText;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Audit\AuditEntry;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Destination;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\TestPhotos;

/*
 * Teams (K-5-02, BIZ-03; 08 §10): the owner of a verified business invites people by their phone
 * number as managers or agents. The answer never says whether the number has an account; a
 * member who holds it is told, a number without an account is sent nothing. Whoever signs in with
 * the number verified accepts or declines, until the invitation expires. Team members' ads show
 * the business's badge and sell as a trader's; the business's profile lists their ads. Only the
 * owner manages the team; the owner stays.
 */

const TEAM_OWNER = '+94771234567';
const TEAM_INVITEE = '+94772222222';

beforeEach(function (): void {
    config(['features.business_accounts.default' => true]);
    $this->owner = User::factory()->withPhone(TEAM_OWNER)->create(['display_name' => 'Nimal Perera', 'kind' => MemberKind::Trader]);
    $this->business = teamBusiness($this->owner);
    $this->invitee = User::factory()->withPhone(TEAM_INVITEE)->create(['display_name' => 'Kamal Silva']);
});

/** A business the owner applied for, verified by staff (Identity's approved verification included). */
function teamBusiness(User $owner, string $status = 'verified'): Business
{
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id,
        'owner_user_id' => $owner->id,
        'name' => 'Lanka Motors',
        'slug' => 'lanka-motors',
        'type' => BusinessType::Company,
        'registration_no' => 'PV/'.$owner->id.'123',
        'verification_status' => $status,
        'verified_at' => $status === 'verified' ? now() : null,
        'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);
    UserVerification::query()->create([
        'user_id' => $owner->id, 'type' => UserVerification::BUSINESS, 'business_id' => $business->id, 'subject_name' => 'Lanka Motors',
        'document_type' => VerificationDocument::cases()[0], 'documents' => [],
        'status' => $status === 'verified' ? VerificationStatus::Approved : VerificationStatus::Pending,
    ]);

    return $business;
}

/** Puts a member in the team at once, as accepting an invitation does. */
function joinTeamAs(Business $business, User $member, string $role = 'agent'): void
{
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $member->id, 'role' => $role, 'invited_by' => $business->owner_user_id, 'created_at' => now()]);
    app(Affiliations::class)->join($member->id, $business->id);
}

function teamInvite(string $phone, string $role = 'agent'): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/team/invitations', ['phone' => $phone, 'role' => $role]);
}

function teamAdOf(User $seller, string $kind = 'private'): Listing
{
    return Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'seller_kind' => $kind, 'published_at' => now(), 'expires_at' => now()->addDays(30)]);
}

it('is closed while the business_accounts flag is off', function (): void {
    config(['features.business_accounts.default' => false]);
    actAs(TEAM_OWNER);

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
    teamInvite('0772222222')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/invitations')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
    expect(BusinessInvitation::query()->count())->toBe(0);
});

it('answers the same whether or not the number has an account, and tells only a member who holds it', function (): void {
    actAs(TEAM_OWNER);
    ArrayDriver::reset();

    $known = teamInvite('077 222 2222')->assertCreated();
    $unknown = teamInvite('+94 77 333 3333', 'manager')->assertCreated();

    // Both answers are the team with the invitations waiting, by masked number only.
    expect(array_keys((array) $known->json('data')))->toBe(array_keys((array) $unknown->json('data')))
        ->and($unknown->json('data.invitations.*.phone'))->toBe(['077 ••• 3333', '077 ••• 2222'])
        ->and($unknown->json('data.invitations.0.role'))->toBe('manager')
        ->and($unknown->getContent())->not->toContain('2222222')->not->toContain('3333333');

    // The number is kept only as a keyed hash.
    $invitation = BusinessInvitation::query()->where('phone_hash', Destination::hash('+94772222222'))->sole();
    expect(json_encode($invitation->getAttributes()))->not->toContain('772222222')
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();

    // The member who holds the number is told in the notification centre; nothing goes by SMS,
    // and nothing at all to a number without an account.
    expect(MemberNotification::query()->where('user_id', $this->invitee->id)->where('type', 'team_invited')->count())->toBe(1)
        ->and(MemberNotification::query()->count())->toBe(1)
        ->and(collect(ArrayDriver::$sent)->where('channel', 'sms')->all())->toBe([])
        ->and(collect(ArrayDriver::$sent)->pluck('destination')->all())->not->toContain('+94773333333')
        ->and(AuditEntry::query()->where('action', 'business.team.invited')->count())->toBe(2);

    $notice = MemberNotification::query()->where('user_id', $this->invitee->id)->sole();
    $sinhala = app(NoticeText::class)->of(NoticeType::TeamInvited, $notice->data, Locale::Sinhala);
    expect($sinhala['path'])->toBe('/account')
        ->and($sinhala['text'])->toContain('Lanka Motors')->toContain('නියෝජිත')
        ->and(app(NoticeText::class)->of(NoticeType::TeamInvited, $notice->data, Locale::English)['text'])->toStartWith('Lanka Motors invites you to its team as an agent.');
});

it('lets the member who holds the number accept: they join, sell as a trader and show the badge', function (): void {
    $ad = teamAdOf($this->invitee);
    actAs(TEAM_OWNER);
    teamInvite('0772222222')->assertCreated();

    Event::fake([SellerAdsChanged::class]);
    actAs(TEAM_INVITEE);
    $waiting = test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/invitations')->assertOk()
        ->assertJsonPath('data.can_accept', true)
        ->assertJsonPath('data.invitations.0.business', 'Lanka Motors')
        ->assertJsonPath('data.invitations.0.shop', $this->owner->public_id)
        ->assertJsonPath('data.invitations.0.role', 'agent')
        ->assertJsonPath('data.invitations.0.phone', '077 ••• 2222');
    $id = (string) $waiting->json('data.invitations.0.id');

    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/accept")->assertOk()
        ->assertJsonPath('data.business.name', 'Lanka Motors')
        ->assertJsonPath('data.business.shop', $this->owner->public_id)
        ->assertJsonPath('data.role', 'agent')
        ->assertJsonPath('data.can_manage', false)
        ->assertJsonPath('data.invitations', [])
        ->assertJsonPath('data.members.0.role', 'owner')
        ->assertJsonPath('data.members.0.phone', '077 ••• 4567')
        ->assertJsonPath('data.members.1.name', 'Kamal Silva')
        ->assertJsonPath('data.members.1.you', true);

    $this->invitee->refresh();
    expect($this->invitee->kind)->toBe(MemberKind::Trader)
        ->and($this->invitee->business_id)->toBe($this->business->id)
        ->and($ad->refresh()->seller_kind)->toBe('trader')
        ->and(BusinessInvitation::query()->sole()->status)->toBe('accepted')
        ->and(MemberNotification::query()->where('user_id', $this->owner->id)->where('type', 'team_joined')->sole()->data['name'])->toBe('Kamal Silva')
        ->and(AuditEntry::query()->where('action', 'business.team.joined')->sole()->actor_id)->toBe($this->invitee->id);
    Event::assertDispatched(SellerAdsChanged::class, fn (SellerAdsChanged $event): bool => $event->sellerId === $this->invitee->id && $event->listingIds === [$ad->id]);

    $facts = app(TrustFacts::class)->of([$this->invitee->id])[$this->invitee->id];
    expect($facts->verifiedBusiness)->toBe('Lanka Motors')->and($facts->shop)->toBe($this->owner->public_id);
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/ads/{$ad->public_id}")->assertOk()
        ->assertJsonPath('data.seller.verified_business', 'Lanka Motors')
        ->assertJsonPath('data.seller.shop', $this->owner->public_id)
        ->assertJsonPath('data.seller.kind', 'trader');

    // The member's business account says whose team they are in; they cannot apply for another.
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertOk()
        ->assertJsonPath('data.membership.business', 'Lanka Motors')
        ->assertJsonPath('data.membership.role', 'agent')
        ->assertJsonPath('data.can_apply', false);
});

it('waits for whoever signs in with a number that had no account', function (): void {
    actAs(TEAM_OWNER);
    teamInvite('0778888888', 'manager')->assertCreated();
    expect(MemberNotification::query()->count())->toBe(0);

    actAs('+94778888888');
    $id = test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/invitations')->assertOk()->json('data.invitations.0.id');
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/accept")->assertOk()->assertJsonPath('data.role', 'manager');
    expect(BusinessMember::query()->where('business_id', $this->business->id)->count())->toBe(2);
});

it('lets an invitation expire, and lets only the holder of the number answer it', function (): void {
    actAs(TEAM_OWNER);
    teamInvite('0772222222')->assertCreated();
    $id = BusinessInvitation::query()->sole()->public_id;

    actAs('+94776666666');
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/invitations')->assertOk()->assertJsonPath('data.invitations', []);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/accept")->assertNotFound();

    $this->travel(8)->days();
    actAs(TEAM_INVITEE);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/invitations')->assertOk()->assertJsonPath('data.invitations', []);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/accept")->assertStatus(409)->assertJsonPath('error.code', 'invitation_closed');
    expect(BusinessMember::query()->where('user_id', $this->invitee->id)->exists())->toBeFalse();

    // The owner no longer sees it waiting, and may invite the number again.
    actAs(TEAM_OWNER);
    teamInvite('0772222222')->assertCreated()->assertJsonCount(1, 'data.invitations');
});

it('declines an invitation without telling anyone', function (): void {
    actAs(TEAM_OWNER);
    teamInvite('0772222222')->assertCreated();
    $id = BusinessInvitation::query()->sole()->public_id;

    actAs(TEAM_INVITEE);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/decline")->assertNoContent();
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/accept")->assertStatus(409)->assertJsonPath('error.code', 'invitation_closed');

    expect(BusinessInvitation::query()->sole()->status)->toBe('declined')
        ->and(MemberNotification::query()->where('user_id', $this->owner->id)->exists())->toBeFalse()
        ->and(AuditEntry::query()->where('action', 'business.team.declined')->exists())->toBeTrue();
});

it('keeps a member in one business at a time', function (): void {
    actAs(TEAM_OWNER);
    teamInvite('0772222222')->assertCreated();
    $id = BusinessInvitation::query()->sole()->public_id;

    // A member who owns a business of their own cannot join another's team.
    teamBusiness($this->invitee, 'pending');
    actAs(TEAM_INVITEE);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/invitations')->assertOk()->assertJsonPath('data.can_accept', false);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/invitations/{$id}/accept")->assertStatus(409)->assertJsonPath('error.code', 'already_in_business');

    // A member of a team cannot apply for a business of their own.
    $agent = User::factory()->withPhone('+94774444444')->create();
    joinTeamAs($this->business, $agent);
    Storage::fake('local');
    actAs('+94774444444');
    test()->withHeaders(fromWebsite())->post('/api/v1/me/business', [
        'name' => 'Agent Motors', 'type' => 'sole_proprietorship', 'registration_no' => 'WCO/999', 'document' => 'business_registration',
        'photos' => [UploadedFile::fake()->createWithContent('paper.jpg', TestPhotos::jpeg(TestPhotos::image(400, 300)))],
    ], ['Accept' => 'application/json'])->assertStatus(409)->assertJsonPath('error.code', 'in_a_team');
    expect(Business::query()->where('owner_user_id', $agent->id)->exists())->toBeFalse();
});

it('refuses invitations a business cannot send', function (): void {
    $member = User::factory()->withPhone('+94774444444')->create();
    joinTeamAs($this->business, $member);
    actAs(TEAM_OWNER);

    expect(array_keys((array) teamInvite('0771234567')->assertUnprocessable()->json('error.fields')))->toBe(['phone'])
        ->and(array_keys((array) teamInvite('011 234 5678')->assertUnprocessable()->json('error.fields')))->toBe(['phone'])
        ->and(array_keys((array) teamInvite('0772222222', 'owner')->assertUnprocessable()->json('error.fields')))->toBe(['role']);
    teamInvite('0774444444')->assertStatus(409)->assertJsonPath('error.code', 'already_in_team');
    teamInvite('0772222222')->assertCreated();
    teamInvite('077-222-2222')->assertStatus(409)->assertJsonPath('error.code', 'already_invited');

    // Three seats: the owner, the member and the invitation waiting.
    config(['members.team.max_members' => 3]);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertOk()->assertJsonPath('data.can_invite', false);
    teamInvite('0775555555')->assertStatus(409)->assertJsonPath('error.code', 'team_full')
        ->assertJsonPath('error.message', 'Your team is full. Its size limit is 3, counting you and the invitations waiting.');

    // Once plan limits are on, the plan sets the team's size: the free plan has the owner alone (13 §4.2).
    config(['members.team.max_members' => 10, 'features.plan_limits.default' => true]);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertOk()
        ->assertJsonPath('data.max_members', 1)->assertJsonPath('data.can_invite', false);
    teamInvite('0775555555')->assertStatus(409)->assertJsonPath('error.code', 'team_full');
    config(['features.plan_limits.default' => false]);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertOk()->assertJsonPath('data.max_members', 10);

    // Only a verified business invites.
    $this->business->forceFill(['verification_status' => 'revoked'])->save();
    teamInvite('0775555555')->assertStatus(409)->assertJsonPath('error.code', 'business_not_verified');
    expect(BusinessInvitation::query()->count())->toBe(1);
});

it('limits how many invitations an owner sends', function (): void {
    config(['limits.limits.team_invite' => [['max' => 2, 'per' => 86_400, 'by' => 'user']]]);
    actAs(TEAM_OWNER);

    teamInvite('0772222222')->assertCreated();
    teamInvite('0773333333')->assertCreated();
    teamInvite('0775555555')->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
    expect(BusinessInvitation::query()->count())->toBe(2);
});

it('lets only the owner manage the team, and never removes the owner or changes their role', function (): void {
    joinTeamAs($this->business, $this->invitee, 'manager');

    actAs(TEAM_INVITEE);
    $seen = test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertOk()
        ->assertJsonPath('data.can_manage', false)
        ->assertJsonPath('data.can_invite', false)
        ->assertJsonPath('data.members.0.phone', '077 ••• 4567');
    expect($seen->getContent())->not->toContain('1234567');
    teamInvite('0773333333')->assertForbidden()->assertJsonPath('error.code', 'not_business_owner');
    test()->withHeaders(fromWebsite())->patchJson("/api/v1/me/business/team/{$this->owner->public_id}", ['role' => 'agent'])->assertForbidden();
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/business/team/{$this->owner->public_id}")->assertForbidden();

    actAs(TEAM_OWNER);
    test()->withHeaders(fromWebsite())->patchJson("/api/v1/me/business/team/{$this->owner->public_id}", ['role' => 'agent'])->assertStatus(409)->assertJsonPath('error.code', 'owner_stays');
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/business/team/{$this->owner->public_id}")->assertStatus(409)->assertJsonPath('error.code', 'owner_stays');
    test()->withHeaders(fromWebsite())->deleteJson('/api/v1/me/business/membership')->assertStatus(409)->assertJsonPath('error.code', 'owner_stays');
    test()->withHeaders(fromWebsite())->patchJson('/api/v1/me/business/team/'.Str::ulid(), ['role' => 'agent'])->assertNotFound();

    test()->withHeaders(fromWebsite())->patchJson("/api/v1/me/business/team/{$this->invitee->public_id}", ['role' => 'agent'])->assertOk()
        ->assertJsonPath('data.members.1.role', 'agent')
        ->assertJsonPath('data.members.1.role_label', 'Agent');
    expect(MemberNotification::query()->where('user_id', $this->invitee->id)->where('type', 'team_role_changed')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'business.team.role_changed')->sole()->before)->toBe(['role' => 'manager']);

    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/business/team/{$this->invitee->public_id}")->assertNoContent();
    expect($this->invitee->refresh()->business_id)->toBeNull()
        ->and($this->invitee->kind)->toBe(MemberKind::Private)
        ->and(BusinessMember::query()->where('user_id', $this->invitee->id)->exists())->toBeFalse()
        ->and(MemberNotification::query()->where('user_id', $this->invitee->id)->where('type', 'team_removed')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'business.team.removed')->exists())->toBeTrue();

    // The owner cancels an invitation that waits.
    teamInvite('0773333333')->assertCreated();
    $id = BusinessInvitation::query()->sole()->public_id;
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/business/team/invitations/{$id}")->assertNoContent();
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/business/team/invitations/{$id}")->assertStatus(409)->assertJsonPath('error.code', 'invitation_closed');
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertJsonPath('data.invitations', []);
});

it('takes the badge away when a member leaves; they keep their ads, and the owner is told', function (): void {
    joinTeamAs($this->business, $this->invitee);
    $ad = teamAdOf($this->invitee, 'trader');

    Event::fake([SellerAdsChanged::class]);
    actAs(TEAM_INVITEE);
    test()->withHeaders(fromWebsite())->deleteJson('/api/v1/me/business/membership')->assertNoContent();

    expect($this->invitee->refresh()->business_id)->toBeNull()
        ->and($this->invitee->kind)->toBe(MemberKind::Private)
        ->and($ad->refresh()->seller_kind)->toBe('private')
        ->and($ad->user_id)->toBe($this->invitee->id)
        ->and(app(TrustFacts::class)->of([$this->invitee->id])[$this->invitee->id]->verifiedBusiness)->toBeNull()
        ->and(MemberNotification::query()->where('user_id', $this->owner->id)->where('type', 'team_left')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'business.team.left')->sole()->actor_id)->toBe($this->invitee->id);
    Event::assertDispatched(SellerAdsChanged::class, fn (SellerAdsChanged $event): bool => $event->sellerId === $this->invitee->id);

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/team')->assertNotFound()->assertJsonPath('error.code', 'no_team');
    test()->withHeaders(fromWebsite())->deleteJson('/api/v1/me/business/membership')->assertNotFound();
});

it('lists the team\'s ads on the business\'s profile, and names the business on a member\'s', function (): void {
    joinTeamAs($this->business, $this->invitee);
    $own = teamAdOf($this->owner, 'trader');
    $theirs = teamAdOf($this->invitee, 'trader');

    $profile = test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/sellers/{$this->owner->public_id}")->assertOk()
        ->assertJsonPath('data.live_ads', 2)
        ->assertJsonPath('data.verified_business', 'Lanka Motors')
        ->assertJsonPath('data.shop', $this->owner->public_id);
    expect($profile->json('data.ads.*.id'))->toEqualCanonicalizing([$own->public_id, $theirs->public_id]);

    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/sellers/{$this->invitee->public_id}")->assertOk()
        ->assertJsonPath('data.live_ads', 1)
        ->assertJsonPath('data.ads.0.id', $theirs->public_id)
        ->assertJsonPath('data.verified_business', 'Lanka Motors')
        ->assertJsonPath('data.shop', $this->owner->public_id);

    // A team with ads gives a business without ads of its own a profile too.
    $own->forceFill(['status' => ListingStatus::Draft])->save();
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/sellers/{$this->owner->public_id}")->assertOk()->assertJsonPath('data.live_ads', 1);
});

it('follows the owner\'s verification: a withdrawn badge leaves the team\'s ads too', function (): void {
    joinTeamAs($this->business, $this->invitee);
    $ad = teamAdOf($this->invitee, 'trader');
    $verification = UserVerification::query()->where('user_id', $this->owner->id)->sole();

    Event::fake([SellerAdsChanged::class]);
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/businesses/{$verification->public_id}/revoke", ['reason' => 'The registration number belongs to another business.'])->assertRedirect('/staff/businesses');

    expect(app(TrustFacts::class)->of([$this->invitee->id])[$this->invitee->id]->verifiedBusiness)->toBeNull();
    Event::assertDispatched(SellerAdsChanged::class, fn (SellerAdsChanged $event): bool => $event->sellerId === $this->invitee->id && $event->listingIds === [$ad->id]);

    // While business accounts are off, no badge either.
    $verification->refresh()->forceFill(['status' => VerificationStatus::Approved])->save();
    expect(app(TrustFacts::class)->of([$this->invitee->id])[$this->invitee->id]->verifiedBusiness)->toBe('Lanka Motors');
    config(['features.business_accounts.default' => false]);
    expect(app(TrustFacts::class)->of([$this->invitee->id])[$this->invitee->id]->verifiedBusiness)->toBeNull();
});

it('shows staff the team, read only', function (): void {
    joinTeamAs($this->business, $this->invitee, 'manager');
    $verification = UserVerification::query()->where('user_id', $this->owner->id)->sole();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get("/staff/businesses/{$verification->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page->component('businesses/Show')
        ->where('team.members.0.role', 'owner')
        ->where('team.members.1.name', 'Kamal Silva')
        ->where('team.members.1.role_label', 'Manager')
        ->where('team.invitations', 'No invitation waiting.'));
});

it('gives each member their part in their copy, and ends the team when the owner closes their account', function (): void {
    joinTeamAs($this->business, $this->invitee, 'manager');
    actAs(TEAM_OWNER);
    teamInvite('0773333333')->assertCreated();
    $data = app(BusinessPersonalData::class);

    $owner = $data->export($this->owner->id);
    expect($owner['businesses'][0])->toMatchArray(['name' => 'Lanka Motors', 'role' => 'owner'])
        ->and($owner['team_invitations_sent'][0])->toMatchArray(['business' => 'Lanka Motors', 'role' => 'agent', 'status' => 'pending'])
        ->and(json_encode($owner))->not->toContain('773333333');
    $member = $data->export($this->invitee->id);
    expect($member['businesses'][0])->toMatchArray(['name' => 'Lanka Motors', 'role' => 'manager'])
        ->and($member['businesses'][0])->not->toHaveKey('registration_no');

    // A member who closes their account leaves the team; the owner is told.
    $data->close($this->invitee->id);
    expect(BusinessMember::query()->where('user_id', $this->invitee->id)->exists())->toBeFalse()
        ->and($this->invitee->refresh()->business_id)->toBeNull()
        ->and(MemberNotification::query()->where('user_id', $this->owner->id)->where('type', 'team_left')->exists())->toBeTrue();

    // The owner closing ends the team and the invitations; each member is told.
    $agent = User::factory()->withPhone('+94774444444')->create();
    joinTeamAs($this->business, $agent);
    $data->close($this->owner->id);
    expect($this->business->refresh()->status)->toBe('closed')
        ->and(BusinessMember::query()->where('business_id', $this->business->id)->pluck('user_id')->all())->toBe([$this->owner->id])
        ->and($agent->refresh()->business_id)->toBeNull()
        ->and(BusinessInvitation::query()->sole()->status)->toBe('cancelled')
        ->and(MemberNotification::query()->where('user_id', $agent->id)->where('type', 'team_removed')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'business.team.closed')->sole()->after)->toBe(['members' => 1, 'invitations' => 1]);

    $data->erase($this->owner->id);
    expect(BusinessInvitation::query()->count())->toBe(0)->and(Business::query()->count())->toBe(0);
});

it('deletes invitations 30 days after they ended', function (): void {
    $row = fn (string $status, ?int $answeredDaysAgo, int $expiresInDays): BusinessInvitation => BusinessInvitation::query()->create([
        'business_id' => $this->business->id, 'phone_hash' => Destination::hash('+9477'.random_int(1_000_000, 9_999_999)), 'phone_masked' => '077 ••• 0000',
        'role' => 'agent', 'invited_by' => $this->owner->id, 'status' => $status,
        'responded_at' => $answeredDaysAgo === null ? null : now()->subDays($answeredDaysAgo), 'expires_at' => now()->addDays($expiresInDays),
    ]);
    $row('accepted', 31, -30);
    $recent = $row('declined', 29, -28);
    $row('pending', null, -31);
    $waiting = $row('pending', null, 5);
    $rule = app(BusinessRetention::class)->rules()['team_invitations'];

    expect($rule())->toBe(2)
        ->and(BusinessInvitation::query()->pluck('id')->all())->toEqualCanonicalizing([$recent->id, $waiting->id])
        ->and($rule())->toBe(0);
});
