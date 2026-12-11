<?php

declare(strict_types=1);

use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Actions\IdentityPersonalData;
use App\Modules\Identity\Actions\IdentityRetention;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserVerification;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Audit\AuditEntry;
use App\Shared\I18n\Locale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\TestPhotos;

/*
 * Business accounts (K-5-01, BIZ-01): a member applies with photos of the business's registration
 * papers; the photos are cleaned of metadata and location before staff see them; staff verify or
 * refuse with a reason the member reads; a verified business shows a "Verified business" badge on
 * its ads, profile and chats while the `business_accounts` flag is on; the photos are deleted 30
 * days after the decision, and the account's closing and erasure take them too.
 */

beforeEach(function (): void {
    Storage::fake('local');
    config(['features.business_accounts.default' => true]);
});

/** @param  array<string, mixed>  $changes */
function applyAsBusiness(array $changes = [], ?array $photos = null): TestResponse
{
    // Accept only on this request: headers set with withHeaders() stay for the rest of the test.
    return test()->withHeaders(fromWebsite())->post('/api/v1/me/business', [
        'name' => 'Lanka Motors',
        'type' => 'sole_proprietorship',
        'registration_no' => 'WCO/12345',
        'document' => 'business_registration',
        'photos' => $photos ?? [UploadedFile::fake()->createWithContent('paper.jpg', TestPhotos::jpegWithGps())],
        ...$changes,
    ], ['Accept' => 'application/json']);
}

function applicant(): User
{
    signInMemberByCode('+94771234567')->assertOk();

    return User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
}

it('is closed while the business_accounts flag is off', function (): void {
    config(['features.business_accounts.default' => false]);
    applicant();

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('shows a member with no business the form, in their language', function (): void {
    applicant();

    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'si'])->getJson('/api/v1/me/business')->assertOk()
        ->assertJsonPath('data.business', null)
        ->assertJsonPath('data.verification', null)
        ->assertJsonPath('data.can_apply', true)
        ->assertJsonPath('data.max_photos', 3)
        ->assertJsonPath('data.documents.0.value', 'business_registration')
        ->assertJsonPath('data.documents.0.label', 'ව්‍යාපාර ලියාපදිංචි සහතිකය');
});

it('takes the papers, cleans the photos of their location, and waits for staff', function (): void {
    $me = applicant();

    applyAsBusiness()->assertStatus(202)
        ->assertJsonPath('data.business.name', 'Lanka Motors')
        ->assertJsonPath('data.business.registration_no', 'WCO/12345')
        ->assertJsonPath('data.business.verification', 'pending')
        ->assertJsonPath('data.verification.status', 'pending')
        ->assertJsonPath('data.verification.photos', 1)
        ->assertJsonPath('data.can_apply', false);

    $verification = UserVerification::query()->where('user_id', $me->id)->sole();
    expect($verification->document_last4)->toBe('2345')
        ->and($verification->documents[0]['state'])->toBe('ready');
    $files = Storage::disk('local')->allFiles('verifications/'.$verification->public_id);
    expect($files)->toBe(['verifications/'.$verification->public_id.'/0.webp']);
    $clean = Storage::disk('local')->get($files[0]);
    expect($clean)->not->toContain(TestPhotos::latitudeBytes())->and($clean)->not->toContain('Exif');

    expect(Business::query()->where('owner_user_id', $me->id)->sole()->verification_status)->toBe('pending')
        ->and(BusinessMember::query()->where('user_id', $me->id)->sole()->role)->toBe('owner')
        ->and(AuditEntry::query()->where('action', 'identity.verification.submitted')->exists())->toBeTrue();

    // One waits at a time.
    applyAsBusiness()->assertStatus(409)->assertJsonPath('error.code', 'verification_pending');
});

it('refuses a file that is not a photo, a bad number and too many photos', function (): void {
    applicant();

    $refused = static fn (TestResponse $response): array => array_keys((array) $response->assertUnprocessable()->json('error.fields'));

    expect($refused(applyAsBusiness(photos: [UploadedFile::fake()->createWithContent('paper.pdf', '%PDF-1.7 not a photo')])))->toBe(['photos.0'])
        ->and($refused(applyAsBusiness(['registration_no' => '<script>'])))->toBe(['registration_no'])
        ->and($refused(applyAsBusiness(['name' => 'www.example.com'])))->toBe(['name']);
    $photo = fn () => UploadedFile::fake()->createWithContent('paper.jpg', TestPhotos::jpeg(TestPhotos::image(800, 600)));
    expect($refused(applyAsBusiness(photos: [$photo(), $photo(), $photo(), $photo()])))->toBe(['photos']);

    expect(UserVerification::query()->count())->toBe(0);
});

it('lets staff with the permission see the papers, and audits it', function (): void {
    $me = applicant();
    applyAsBusiness()->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $me->id)->sole();

    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/businesses')->assertForbidden();
    $this->get("/staff/businesses/{$verification->public_id}/documents/0")->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/businesses')->assertOk()->assertInertia(fn (Page $page) => $page->component('businesses/Index')
        ->where('verifications.total', 1)
        ->where('verifications.rows.0.name', 'Lanka Motors'));
    $this->get("/staff/businesses/{$verification->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page->component('businesses/Show')
        ->where('verification.status', 'pending')
        ->where('business.registration_no', 'WCO/12345')
        ->where('verification.documents.0.state', 'ready')
        ->has('reasons', 5));
    expect(AuditEntry::query()->where('action', 'identity.verification.viewed')->count())->toBe(1);

    $photo = $this->get("/staff/businesses/{$verification->public_id}/documents/0")->assertOk();
    expect($photo->headers->get('Content-Type'))->toBe('image/webp')
        ->and($photo->headers->get('Cache-Control'))->toContain('no-store');
    $this->get("/staff/businesses/{$verification->public_id}/documents/1")->assertNotFound();
});

it('verifies a business: its ads sell as a business and show the badge, and the member is told', function (): void {
    $me = applicant();
    $ad = Listing::factory()->create(['user_id' => $me->id, 'status' => ListingStatus::Live, 'seller_kind' => 'private', 'published_at' => now(), 'expires_at' => now()->addDays(30)]);
    applyAsBusiness()->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $me->id)->sole();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/businesses/{$verification->public_id}/approve")->assertRedirect('/staff/businesses');

    expect($verification->refresh()->status)->toBe(VerificationStatus::Approved)
        ->and($me->refresh()->kind)->toBe(MemberKind::Trader)
        ->and($ad->refresh()->seller_kind)->toBe('trader')
        ->and(Business::query()->where('owner_user_id', $me->id)->sole()->verification_status)->toBe('verified')
        ->and(MemberNotification::query()->where('user_id', $me->id)->where('type', 'business_verified')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'identity.verification.approved')->exists())->toBeTrue();

    expect(app(TrustFacts::class)->of([$me->id])[$me->id]->verifiedBusiness)->toBe('Lanka Motors')
        ->and(app(AdCards::class)->of([$ad->public_id], Locale::English)[$ad->public_id]->sellerVerifiedBusiness)->toBeTrue();
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/ads/{$ad->public_id}")->assertOk()
        ->assertJsonPath('data.seller.verified_business', 'Lanka Motors')
        ->assertJsonPath('data.seller.kind', 'trader');
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/sellers/{$me->public_id}")->assertOk()
        ->assertJsonPath('data.verified_business', 'Lanka Motors');

    // A decided verification is not decided again.
    $this->post("/staff/businesses/{$verification->public_id}/reject", ['reason_code' => 'mismatch']);
    expect($verification->refresh()->status)->toBe(VerificationStatus::Approved);

    // No badge while the offer is off.
    config(['features.business_accounts.default' => false]);
    expect(app(TrustFacts::class)->of([$me->id])[$me->id]->verifiedBusiness)->toBeNull();
});

it('refuses with a reason the member reads in their language, and lets them send new papers', function (): void {
    $me = applicant();
    applyAsBusiness()->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $me->id)->sole();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/businesses/{$verification->public_id}/reject", ['reason_code' => 'unreadable', 'note' => 'The bottom of the page is dark.'])->assertRedirect('/staff/businesses');

    expect(MemberNotification::query()->where('user_id', $me->id)->where('type', 'business_not_verified')->exists())->toBeTrue()
        ->and($me->refresh()->kind)->toBe(MemberKind::Private);
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'ta'])->getJson('/api/v1/me/business')->assertOk()
        ->assertJsonPath('data.business.verification', 'rejected')
        ->assertJsonPath('data.verification.reason.code', 'unreadable')
        ->assertJsonPath('data.verification.reason.label', 'புகைப்படத்தை எங்களால் படிக்க முடியவில்லை')
        ->assertJsonPath('data.verification.note', 'The bottom of the page is dark.')
        ->assertJsonPath('data.can_apply', true);

    applyAsBusiness(['name' => 'Lanka Motors (Pvt) Ltd', 'type' => 'company', 'document' => 'incorporation'])->assertStatus(202)
        ->assertJsonPath('data.verification.status', 'pending')
        ->assertJsonPath('data.business.name', 'Lanka Motors (Pvt) Ltd');
    expect(Business::query()->where('owner_user_id', $me->id)->count())->toBe(1);
});

it('withdraws a badge only with a written reason', function (): void {
    $me = applicant();
    applyAsBusiness()->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $me->id)->sole();
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/businesses/{$verification->public_id}/approve");

    $this->from("/staff/businesses/{$verification->public_id}")->post("/staff/businesses/{$verification->public_id}/revoke", ['reason' => 'fake'])->assertRedirect();
    expect(staffErrorsOn("/staff/businesses/{$verification->public_id}"))->toHaveKey('reason')
        ->and($verification->refresh()->status)->toBe(VerificationStatus::Approved);
    $this->post("/staff/businesses/{$verification->public_id}/revoke", ['reason' => 'The registration number belongs to another business.'])->assertRedirect('/staff/businesses');

    expect($verification->refresh()->status)->toBe(VerificationStatus::Revoked)
        ->and(app(TrustFacts::class)->of([$me->id])[$me->id]->verifiedBusiness)->toBeNull()
        ->and(MemberNotification::query()->where('user_id', $me->id)->where('type', 'business_withdrawn')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'identity.verification.revoked')->sole()->reason)->toBe('The registration number belongs to another business.');
});

it('deletes the photos 30 days after the decision and keeps the outcome', function (): void {
    $me = applicant();
    applyAsBusiness()->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $me->id)->sole();
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/businesses/{$verification->public_id}/approve");
    $folder = 'verifications/'.$verification->public_id;
    $rule = app(IdentityRetention::class)->rules()['verification_documents'];

    $this->travel(29)->days();
    expect($rule())->toBe(0)->and(Storage::disk('local')->allFiles($folder))->not->toBeEmpty();

    $this->travel(2)->days();
    expect($rule())->toBe(1)->and(Storage::disk('local')->allFiles($folder))->toBeEmpty();
    $verification->refresh();
    expect($verification->documents)->toBe([])
        ->and($verification->documents_deleted_at)->not->toBeNull()
        ->and($verification->status)->toBe(VerificationStatus::Approved)
        ->and($verification->document_last4)->toBe('2345');
});

it('gives the member a copy, ends a waiting verification on closing, and erases it', function (): void {
    $me = applicant();
    applyAsBusiness()->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $me->id)->sole();

    $identity = app(IdentityPersonalData::class)->export($me->id);
    expect($identity['verifications'][0])->toMatchArray(['name' => 'Lanka Motors', 'document' => 'business_registration', 'number_ends_with' => '2345', 'status' => 'pending', 'photos' => 1])
        ->and(app(BusinessPersonalData::class)->export($me->id)['businesses'][0])->toMatchArray(['name' => 'Lanka Motors', 'registration_no' => 'WCO/12345', 'role' => 'owner']);

    app(IdentityPersonalData::class)->close($me->id);
    app(BusinessPersonalData::class)->close($me->id);
    expect($verification->refresh()->status)->toBe(VerificationStatus::Withdrawn)
        ->and(Storage::disk('local')->allFiles('verifications'))->toBeEmpty()
        ->and(Business::query()->where('owner_user_id', $me->id)->sole()->status)->toBe('closed');

    app(IdentityPersonalData::class)->erase($me->id);
    app(BusinessPersonalData::class)->erase($me->id);
    expect(UserVerification::query()->count())->toBe(0)
        ->and(Business::query()->count())->toBe(0)
        ->and(BusinessMember::query()->count())->toBe(0);
});
