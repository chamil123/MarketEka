<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\IdentityPersonalData;
use App\Modules\Identity\Actions\IdentityRetention;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserVerification;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Audit\AuditEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\TestPhotos;

/*
 * A member's optional identity check (K-5-10, ACC-08): they send a photo of their identity card,
 * passport or driving licence; the photo is cleaned before staff see it; staff mark the identity
 * as checked or refuse with a reason; a checked member's ads, profile and chats say "ID checked"
 * while `identity_verification` is on, and nothing else about them changes. Only the last four
 * characters of the number are kept; the photos are deleted 30 days after the decision.
 */

beforeEach(function (): void {
    Storage::fake('local');
    config(['features.identity_verification.default' => true]);
});

/** @param  array<string, mixed>  $changes */
function sendIdentityPaper(array $changes = [], ?array $photos = null): TestResponse
{
    return test()->withHeaders(fromWebsite())->post('/api/v1/me/identity-check', [
        'name' => 'Nimal Perera',
        'document' => 'national_id',
        'number' => '1990 1234 5678',
        'photos' => $photos ?? [UploadedFile::fake()->createWithContent('nic.jpg', TestPhotos::jpegWithGps())],
        ...$changes,
    ], ['Accept' => 'application/json']);
}

function identityApplicant(): User
{
    signInMemberByCode('+94771234567')->assertOk();

    return User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
}

it('is closed while the identity_verification flag is off', function (): void {
    config(['features.identity_verification.default' => false]);
    identityApplicant();

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/identity-check')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('shows the form with the identity papers only, in the member\'s language', function (): void {
    identityApplicant();

    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'ta'])->getJson('/api/v1/me/identity-check')->assertOk()
        ->assertJsonPath('data.checked', false)
        ->assertJsonPath('data.check', null)
        ->assertJsonPath('data.can_apply', true)
        ->assertJsonCount(3, 'data.documents')
        ->assertJsonPath('data.documents.0.value', 'national_id')
        ->assertJsonPath('data.documents.1.label', 'கடவுச்சீட்டு');
});

it('takes the paper, cleans the photo, keeps only the end of the number, and lets one wait at a time', function (): void {
    $me = identityApplicant();

    sendIdentityPaper()->assertStatus(202)
        ->assertJsonPath('data.check.status', 'pending')
        ->assertJsonPath('data.check.document', 'national_id')
        ->assertJsonPath('data.check.photos', 1)
        ->assertJsonPath('data.can_apply', false)
        ->assertJsonMissingPath('data.check.name');

    $check = UserVerification::query()->where('user_id', $me->id)->sole();
    expect($check->type)->toBe('identity')
        ->and($check->business_id)->toBeNull()
        ->and($check->document_last4)->toBe('5678')
        ->and($check->documents[0]['state'])->toBe('ready');
    $files = Storage::disk('local')->allFiles('verifications/'.$check->public_id);
    expect($files)->toBe(['verifications/'.$check->public_id.'/0.webp']);
    $clean = Storage::disk('local')->get($files[0]);
    expect($clean)->not->toContain(TestPhotos::latitudeBytes())->and($clean)->not->toContain('Exif');

    // The log has the step, without the name or the number.
    $entry = AuditEntry::query()->where('action', 'identity.id_check.submitted')->sole();
    expect(json_encode($entry->after))->not->toContain('Nimal')->not->toContain('5678');

    sendIdentityPaper()->assertStatus(409)->assertJsonPath('error.code', 'verification_pending');
});

it('refuses a business paper, a bad number, a link as a name and a file that is not a photo', function (): void {
    identityApplicant();

    $refused = static fn (TestResponse $response): array => array_keys((array) $response->assertUnprocessable()->json('error.fields'));

    expect($refused(sendIdentityPaper(['document' => 'business_registration'])))->toBe(['document'])
        ->and($refused(sendIdentityPaper(['number' => '<b>12</b>'])))->toBe(['number'])
        ->and($refused(sendIdentityPaper(['name' => 'www.example.com'])))->toBe(['name'])
        ->and($refused(sendIdentityPaper(photos: [UploadedFile::fake()->createWithContent('nic.pdf', '%PDF-1.7 not a photo')])))->toBe(['photos.0'])
        ->and(UserVerification::query()->count())->toBe(0);
});

it('keeps identity checks and business papers on their own staff pages', function (): void {
    $me = identityApplicant();
    sendIdentityPaper()->assertStatus(202);
    $check = UserVerification::query()->where('user_id', $me->id)->sole();

    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/identity-checks')->assertForbidden();
    $this->get("/staff/identity-checks/{$check->public_id}/documents/0")->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/identity-checks')->assertOk()->assertInertia(fn (Page $page) => $page->component('businesses/Index')
        ->where('kind', 'identity')
        ->where('verifications.total', 1)
        ->where('verifications.rows.0.name', 'Nimal Perera'));
    $this->get('/staff/businesses')->assertOk()->assertInertia(fn (Page $page) => $page->where('kind', 'business')->where('verifications.total', 0));
    $this->get("/staff/identity-checks/{$check->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page->component('businesses/Show')
        ->where('kind', 'identity')
        ->where('verification.number_end', '5678')
        ->where('verification.documents.0.state', 'ready')
        ->where('business', null)
        ->where('reasons.2.help', 'Send your national identity card, your passport or your driving licence.'));
    expect(AuditEntry::query()->where('action', 'identity.id_check.viewed')->count())->toBe(1);

    $photo = $this->get("/staff/identity-checks/{$check->public_id}/documents/0")->assertOk();
    expect($photo->headers->get('Cache-Control'))->toContain('no-store');

    // Not through the businesses' pages.
    $this->get("/staff/businesses/{$check->public_id}")->assertNotFound();
    $this->get("/staff/businesses/{$check->public_id}/documents/0")->assertNotFound();
    $this->post("/staff/businesses/{$check->public_id}/approve")->assertNotFound();
    expect($check->refresh()->status)->toBe(VerificationStatus::Pending);
});

it('marks an identity as checked: the ads, profile and chats say so, and nothing else changes', function (): void {
    $me = identityApplicant();
    $ad = Listing::factory()->create(['user_id' => $me->id, 'status' => ListingStatus::Live, 'seller_kind' => 'private', 'published_at' => now(), 'expires_at' => now()->addDays(30)]);
    sendIdentityPaper()->assertStatus(202);
    $check = UserVerification::query()->where('user_id', $me->id)->sole();
    Event::fake([SellerAdsChanged::class]);

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/identity-checks/{$check->public_id}/approve")->assertRedirect('/staff/identity-checks');

    expect($check->refresh()->status)->toBe(VerificationStatus::Approved)
        ->and($me->refresh()->kind)->toBe(MemberKind::Private)
        ->and($ad->refresh()->seller_kind)->toBe('private')
        ->and(MemberNotification::query()->where('user_id', $me->id)->where('type', 'identity_checked')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'identity.id_check.approved')->exists())->toBeTrue();
    Event::assertDispatched(SellerAdsChanged::class, fn (SellerAdsChanged $event): bool => $event->listingIds === [$ad->id]);

    $facts = app(TrustFacts::class)->of([$me->id])[$me->id];
    expect($facts->identityChecked)->toBeTrue()->and($facts->verifiedBusiness)->toBeNull();
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/ads/{$ad->public_id}")->assertOk()
        ->assertJsonPath('data.seller.id_checked', true)
        ->assertJsonPath('data.seller.kind', 'private');
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/sellers/{$me->public_id}")->assertOk()
        ->assertJsonPath('data.id_checked', true);

    // Checked once: no second paper, and the page says so.
    signInMemberByCode('+94771234567')->assertOk();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/identity-check')->assertOk()
        ->assertJsonPath('data.checked', true)->assertJsonPath('data.can_apply', false);
    sendIdentityPaper()->assertStatus(409)->assertJsonPath('error.code', 'identity_verified');

    // No mark while the check is not offered.
    config(['features.identity_verification.default' => false]);
    expect(app(TrustFacts::class)->of([$me->id])[$me->id]->identityChecked)->toBeFalse();
});

it('refuses with a reason worded for an identity paper, and lets the member send a new one', function (): void {
    $me = identityApplicant();
    sendIdentityPaper()->assertStatus(202);
    $check = UserVerification::query()->where('user_id', $me->id)->sole();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/identity-checks/{$check->public_id}/reject", ['reason_code' => 'mismatch', 'note' => 'The name is spelt another way.'])->assertRedirect('/staff/identity-checks');

    expect(MemberNotification::query()->where('user_id', $me->id)->where('type', 'identity_not_checked')->exists())->toBeTrue()
        ->and(app(TrustFacts::class)->of([$me->id])[$me->id]->identityChecked)->toBeFalse();
    signInMemberByCode('+94771234567')->assertOk();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/identity-check')->assertOk()
        ->assertJsonPath('data.check.status', 'rejected')
        ->assertJsonPath('data.check.reason.code', 'mismatch')
        ->assertJsonPath('data.check.reason.help', 'Give your name and the number exactly as your identity card, passport or licence shows them.')
        ->assertJsonPath('data.check.note', 'The name is spelt another way.')
        ->assertJsonPath('data.can_apply', true);

    sendIdentityPaper(['document' => 'passport', 'number' => 'N1234567'])->assertStatus(202)->assertJsonPath('data.check.document', 'passport');
    expect(UserVerification::query()->where('user_id', $me->id)->count())->toBe(2);
});

it('withdraws the mark only with a written reason', function (): void {
    $me = identityApplicant();
    sendIdentityPaper()->assertStatus(202);
    $check = UserVerification::query()->where('user_id', $me->id)->sole();
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/identity-checks/{$check->public_id}/approve");

    $this->from("/staff/identity-checks/{$check->public_id}")->post("/staff/identity-checks/{$check->public_id}/revoke", ['reason' => 'fake'])->assertRedirect();
    expect($check->refresh()->status)->toBe(VerificationStatus::Approved);
    $this->post("/staff/identity-checks/{$check->public_id}/revoke", ['reason' => 'The card belongs to another person.'])->assertRedirect('/staff/identity-checks');

    expect($check->refresh()->status)->toBe(VerificationStatus::Revoked)
        ->and(app(TrustFacts::class)->of([$me->id])[$me->id]->identityChecked)->toBeFalse()
        ->and(MemberNotification::query()->where('user_id', $me->id)->where('type', 'identity_withdrawn')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'identity.id_check.revoked')->sole()->reason)->toBe('The card belongs to another person.');
});

it('deletes the photos 30 days after the decision, and gives the member their copy', function (): void {
    $me = identityApplicant();
    sendIdentityPaper()->assertStatus(202);
    $check = UserVerification::query()->where('user_id', $me->id)->sole();

    expect(app(IdentityPersonalData::class)->export($me->id)['verifications'][0])
        ->toMatchArray(['type' => 'identity', 'name' => 'Nimal Perera', 'document' => 'national_id', 'number_ends_with' => '5678', 'status' => 'pending', 'photos' => 1]);

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/identity-checks/{$check->public_id}/approve");
    $rule = app(IdentityRetention::class)->rules()['verification_documents'];
    $this->travel(31)->days();

    expect($rule())->toBe(1)
        ->and(Storage::disk('local')->allFiles('verifications/'.$check->public_id))->toBeEmpty()
        ->and($check->refresh()->status)->toBe(VerificationStatus::Approved)
        ->and($check->document_last4)->toBe('5678');
});
