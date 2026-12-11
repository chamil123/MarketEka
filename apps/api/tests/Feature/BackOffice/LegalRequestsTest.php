<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Trust\Contracts\LegalRequestStatus;
use App\Modules\Trust\Models\LegalRequest;
use App\Modules\Trust\Models\LegalRequestTarget;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Sanction;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditEntry;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use App\Shared\Privacy\DataRequestStatus;
use App\Shared\Privacy\DataRequestType;
use App\Shared\Retention\Holds;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Requests from the police, a court or another authority (K-4-20, TRS-12; MODERATION.md §6): the
 * super administrator enters each as it came; what it names is held from the start, past every
 * retention period, until the hold ends; a named ad is taken down under L01 and logged; a copy of a
 * named member's data is prepared for the authority without telling the member; and the request is
 * answered or refused. Every step is audited.
 */

/** A request entered through the back office, as the super administrator would. */
function legalRequest(array $fields = []): LegalRequest
{
    test()->post('/staff/legal-requests/new', [
        'kind' => 'preservation',
        'authority' => 'OIC, Kollupitiya Police Station',
        'reference' => 'CR/1234/2026',
        'received_via' => 'letter',
        'received_at' => now()->setTimezone('Asia/Colombo')->toDateString(),
        'scope' => 'Keep all records of the account and its ads while the complaint is investigated.',
        ...$fields,
    ])->assertRedirect();

    return LegalRequest::query()->latest('id')->firstOrFail();
}

/** A conversation whose last message is that long ago. */
function legalConversation(User $buyer, User $seller, DateTimeInterface $last): Conversation
{
    $conversation = Conversation::query()->create(['listing_id' => chatAd($seller)->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'last_message_at' => $last]);
    Message::query()->create(['public_id' => (string) Str::ulid(), 'conversation_id' => $conversation->id, 'sender_id' => $buyer->id, 'body' => 'Send the advance first.', 'created_at' => $last]);

    return $conversation;
}

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
    $this->member = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Ruwan Jayasinghe', 'locale' => Locale::Sinhala]);
    $this->ad = chatAd($this->member, ['title' => 'iPhone 15 Pro, sealed']);
});

it('is for the super administrator only', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/legal-requests')->assertForbidden();
    $this->post('/staff/legal-requests/new', [])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $this->get('/staff/legal-requests')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('legal-requests/Index')
        ->where('hours', ['disclosure' => 168, 'takedown' => 24, 'preservation' => 48]));
    $this->get('/staff/legal-requests/new')->assertOk()->assertInertia(fn (Page $page) => $page->component('legal-requests/New'));
});

it('enters a request as it came, holds what it names from the start, and is due by its kind', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $buyer = User::factory()->withPhone('+94777654321')->create();
    $conversation = legalConversation($buyer, $this->member, now());

    $this->from('/staff/legal-requests/new')->post('/staff/legal-requests/new', [
        'kind' => 'search', 'authority' => 'X', 'reference' => '', 'received_via' => 'fax', 'received_at' => now()->addDays(2)->toDateString(), 'scope' => 'Short', 'members' => '01JNOTAMEMBER0000000000000',
    ]);
    expect(staffErrorsOn('/staff/legal-requests/new'))->toHaveKey('kind');
    $this->from('/staff/legal-requests/new')->post('/staff/legal-requests/new', [
        'kind' => 'takedown', 'authority' => 'Colombo Magistrate\'s Court', 'reference' => 'B 4421/26', 'received_via' => 'email',
        'received_at' => now()->setTimezone('Asia/Colombo')->toDateString(), 'scope' => 'Remove the advertisement offering the stolen phone.',
        'members' => '01JNOTAMEMBER0000000000000', 'ads' => $this->ad->public_id,
    ]);
    expect(staffErrorsOn('/staff/legal-requests/new'))->toBe(['targets' => 'Nothing was found for: 01JNOTAMEMBER0000000000000.'])
        ->and(LegalRequest::query()->count())->toBe(0);

    $request = legalRequest([
        'kind' => 'takedown',
        'received_at' => now()->subHours(2)->setTimezone('Asia/Colombo')->format('Y-m-d H:i'),
        'members' => $this->member->public_id,
        'ads' => $this->ad->public_id."\n".$this->ad->public_id,
        'conversations' => $conversation->public_id,
    ]);

    expect($request->status)->toBe(LegalRequestStatus::Open)
        ->and($request->staff_id)->toBe($staff->id)
        ->and($request->due_at->diffInHours($request->received_at, true))->toEqual(24.0)
        ->and($request->hold_until?->isAfter(now()->addDays(179)))->toBeTrue()
        ->and($request->hold_until?->isBefore(now()->addDays(182)))->toBeTrue()
        ->and(LegalRequestTarget::query()->count())->toBe(3);
    $holds = app(Holds::class);
    expect($holds->members())->toBe([$this->member->id])
        ->and($holds->without(Holds::LISTING, [$this->ad->id]))->toBe([])
        ->and($holds->without(Holds::CONVERSATION, [$conversation->id]))->toBe([]);
    $entry = AuditEntry::query()->where('action', 'trust.legal.opened')->sole();
    expect($entry->actor_id)->toBe($staff->id)
        ->and($entry->subject_type)->toBe('legal_request')
        ->and($entry->after['targets'] ?? null)->toBe(['member:'.$this->member->public_id, 'ad:'.$this->ad->public_id, 'conversation:'.$conversation->public_id]);

    $this->get("/staff/legal-requests/{$request->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('legal-requests/Show')
        ->where('request.held', true)
        ->where('request.targets.0.label', 'Ruwan Jayasinghe')
        ->where('request.targets.1.label', 'iPhone 15 Pro, sealed')
        ->where('request.targets.1.status', 'live')
        ->where('request.targets.2.parties.seller', 'Ruwan Jayasinghe'));
    $this->get('/staff/legal-requests')->assertInertia(fn (Page $page) => $page
        ->where('requests.total', 1)
        ->where('requests.rows.0.reference', 'CR/1234/2026')
        ->where('requests.rows.0.targets', 3)
        ->where('requests.rows.0.overdue', false));

    // A day later it is overdue (the staff session is kept open across the jump).
    config(['staff.session.idle_minutes' => 60 * 24]);
    $this->travel(23)->hours();
    $this->get('/staff/legal-requests')->assertInertia(fn (Page $page) => $page->where('requests.rows.0.overdue', true));
});

it('names one more member, ad or conversation while the request is open, once each', function (): void {
    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $request = legalRequest(['members' => $this->member->public_id]);
    $url = "/staff/legal-requests/{$request->public_id}";

    $this->from($url)->post("{$url}/targets", ['type' => 'ad', 'reference' => '01JNOTANAD00000000000000000']);
    expect(staffErrorsOn($url))->toHaveKey('reference');
    $this->from($url)->post("{$url}/targets", ['type' => 'member', 'reference' => $this->member->public_id]);
    expect(staffErrorsOn($url))->toBe(['reference' => 'The request already names this.']);

    $this->post("{$url}/targets", ['type' => 'ad', 'reference' => $this->ad->public_id])->assertRedirect($url);
    expect(flashedOn($url)['message'] ?? null)->toBe('Added, and held with the rest.')
        ->and(app(Holds::class)->without(Holds::LISTING, [$this->ad->id]))->toBe([])
        ->and(AuditEntry::query()->where('action', 'trust.legal.target_added')->count())->toBe(1);
});

it('takes a named ad down under L01, once, with no strike and no appeal, and logs it', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $request = legalRequest(['kind' => 'takedown', 'ads' => $this->ad->public_id]);
    $target = LegalRequestTarget::query()->sole();
    $url = "/staff/legal-requests/{$request->public_id}";

    $this->from($url)->post("{$url}/targets/{$target->id}/take-down", ['reason' => 'Gone']);
    expect(staffErrorsOn($url))->toHaveKey('reason')
        ->and($this->ad->refresh()->status)->toBe(ListingStatus::Live);

    $this->post("{$url}/targets/{$target->id}/take-down", ['reason' => 'This ad was removed following a request from an authority.'])->assertRedirect($url);
    expect($this->ad->refresh()->status)->toBe(ListingStatus::Removed)
        ->and(ListingStatusChange::query()->where('listing_id', $this->ad->id)->latest('id')->value('rule_code'))->toBe('L01');
    $decision = ModerationDecision::query()->sole();
    expect($decision->rule_code)->toBe('L01')
        ->and($decision->staff_id)->toBe($staff->id)
        ->and($decision->internal_note)->toContain($request->public_id)
        ->and($decision->internal_note)->toContain('CR/1234/2026')
        ->and(Sanction::query()->count())->toBe(0)
        ->and($target->refresh()->acted_at)->not->toBeNull()
        ->and($target->acted_by)->toBe($staff->id)
        ->and(AuditEntry::query()->where('action', 'trust.legal.taken_down')->sole()->after['ad'] ?? null)->toBe($this->ad->public_id)
        ->and(AuditEntry::query()->where('action', 'listings.listing.removed')->count())->toBe(1);

    // Once only.
    $this->post("{$url}/targets/{$target->id}/take-down", ['reason' => 'This ad was removed following a request from an authority.'])->assertRedirect($url);
    expect(flashedOn($url))->toBe(['tone' => 'error', 'message' => 'This has already been done for this request.'])
        ->and(ModerationDecision::query()->count())->toBe(1);

    // The takedown log.
    $this->get('/staff/legal-requests/takedowns')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('legal-requests/Takedowns')
        ->where('takedowns.total', 1)
        ->where('takedowns.rows.0.ad', $this->ad->public_id)
        ->where('takedowns.rows.0.reference', 'CR/1234/2026')
        ->where('takedowns.rows.0.authority', 'OIC, Kollupitiya Police Station'));

    // L01 is not appealed by the seller.
    signInMemberByCode()->assertOk();
    $this->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$this->ad->public_id}/appeal", ['text' => 'I bought this phone from a shop and have the receipt.'])
        ->assertStatus(409)->assertJsonPath('error.code', 'appeal_not_allowed');
});

it('prepares a copy of a named member\'s data for the authority, without telling the member', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $request = legalRequest(['kind' => 'disclosure', 'members' => $this->member->public_id]);
    $target = LegalRequestTarget::query()->sole();
    $url = "/staff/legal-requests/{$request->public_id}";

    $this->post("{$url}/targets/{$target->id}/copy")->assertRedirect($url);
    $copy = DataRequest::query()->sole();
    expect($copy->type)->toBe(DataRequestType::Disclosure)
        ->and($copy->status)->toBe(DataRequestStatus::Done)
        ->and($copy->locale)->toBe(Locale::English)
        ->and($copy->staff_id)->toBe($staff->id)
        ->and($copy->ready())->toBeTrue()
        ->and($copy->note)->toContain($request->public_id)
        ->and($target->refresh()->data_request_id)->toBe($copy->id)
        ->and(MemberNotification::query()->count())->toBe(0);

    // A second copy waits until this one has expired.
    $this->post("{$url}/targets/{$target->id}/copy")->assertRedirect($url);
    expect(flashedOn($url)['tone'] ?? null)->toBe('error')
        ->and(DataRequest::query()->count())->toBe(1);

    // Not in the members' tracker.
    $this->get('/staff/data-requests')->assertInertia(fn (Page $page) => $page->where('requests.total', 0));
    $this->get("/staff/data-requests/{$copy->public_id}")->assertNotFound();

    $this->from($url)->post("{$url}/targets/{$target->id}/download", ['reason' => '']);
    expect(staffErrorsOn($url))->toHaveKey('reason');
    $response = $this->withHeaders(['X-Inertia' => 'true'])->post("{$url}/targets/{$target->id}/download", ['reason' => 'Handed to the investigating officer under the court order.']);
    $response->assertStatus(409);
    $link = (string) $response->headers->get('X-Inertia-Location');
    $this->flushHeaders()->get($link)->assertOk()->assertHeader('Content-Type', 'application/zip');

    expect(AuditEntry::query()->where('subject_type', 'user')->where('subject_id', $this->member->id)->where('action', 'like', 'privacy.%')->pluck('action')->all())
        ->toBe(['privacy.disclosure.requested', 'privacy.disclosure.ready', 'privacy.disclosure.downloaded'])
        ->and(AuditEntry::query()->where('action', 'privacy.disclosure.downloaded')->sole()->reason)->toBe('Handed to the investigating officer under the court order.')
        ->and(AuditEntry::query()->where('action', 'trust.legal.copy_asked')->count())->toBe(1);

    // The member never sees it in their account.
    signInMemberByCode()->assertOk();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/data-requests')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps what a hold names past its periods until the hold is ended, with a reason', function (): void {
    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $buyer = User::factory()->withPhone('+94777654321')->create();
    $old = legalConversation($buyer, $this->member, now()->subMonths(25));
    $sold = fn (User $seller): Listing => tap(Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Sold, 'title' => 'Samsung S23', 'contact_phone_ids' => [1]]), function (Listing $ad): void {
        ListingStatusChange::query()->create(['listing_id' => $ad->id, 'from_status' => 'live', 'to_status' => 'sold', 'actor_type' => 'system', 'created_at' => now()->subMonths(25)]);
    });
    $theirs = $sold($this->member);
    $others = $sold($buyer);
    $request = legalRequest(['members' => $this->member->public_id, 'hold_until' => now()->setTimezone('Asia/Colombo')->addDays(400)->toDateString()]);
    $url = "/staff/legal-requests/{$request->public_id}";

    // Past their periods: the held member's ad and conversation stay; another seller's ad is emptied.
    $this->artisan('retention:run')->assertSuccessful();
    expect($theirs->refresh()->anonymised_at)->toBeNull()
        ->and($theirs->title)->toBe('Samsung S23')
        ->and($others->refresh()->anonymised_at)->not->toBeNull()
        ->and(Conversation::query()->whereKey($old->id)->exists())->toBeTrue();

    // The member closes their account; its time to be erased comes while the hold lasts.
    app(DataRequests::class)->close($this->member->id, Locale::Sinhala, Actor::user($this->member->id));
    config(['staff.session.idle_minutes' => 60 * 24 * 40]);
    $this->travel(31)->days();
    $this->artisan('retention:run')->assertSuccessful();

    expect(DataRequest::query()->sole()->status)->toBe(DataRequestStatus::Open)
        ->and(AuditEntry::query()->where('action', 'privacy.account.erased')->count())->toBe(0)
        ->and(Conversation::query()->whereKey($old->id)->exists())->toBeTrue()
        ->and($theirs->refresh()->title)->toBe('Samsung S23');
    $this->get('/staff/data-requests')->assertInertia(fn (Page $page) => $page->where('requests.rows.0.held', true));

    // A hold is set from tomorrow to two years ahead, with a reason.
    $this->from($url)->post("{$url}/hold", ['hold_until' => now()->subDay()->toDateString(), 'reason' => 'The court extended the order.']);
    expect(staffErrorsOn($url))->toHaveKey('hold_until');
    $this->from($url)->post("{$url}/hold", ['hold_until' => now()->addDays(800)->toDateString(), 'reason' => 'The court extended the order.']);
    expect(staffErrorsOn($url))->toHaveKey('hold_until');
    $this->from($url)->post("{$url}/release", ['reason' => 'No']);
    expect(staffErrorsOn($url))->toHaveKey('reason')
        ->and($request->refresh()->holding())->toBeTrue();

    $this->post("{$url}/release", ['reason' => 'The police confirmed the investigation is closed.'])->assertRedirect($url);
    expect($request->refresh()->hold_until)->toBeNull()
        ->and(AuditEntry::query()->where('action', 'trust.legal.hold_released')->sole()->reason)->toBe('The police confirmed the investigation is closed.')
        ->and(app(Holds::class)->members())->toBe([]);

    $this->artisan('retention:run')->assertSuccessful();
    expect(DataRequest::query()->sole()->status)->toBe(DataRequestStatus::Done)
        ->and(AuditEntry::query()->where('action', 'privacy.account.erased')->count())->toBe(1)
        ->and(Conversation::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and($theirs->refresh()->title)->toBe('');
});

it('answers or refuses a request, then keeps it 7 years once no hold lasts', function (): void {
    // Times are stored to the second: a clock that ticked over a second between the answer and the
    // jump of 7 years would make the request 7 years and a fraction old, and the test flaky.
    $this->freezeSecond();
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $request = legalRequest(['members' => $this->member->public_id]);
    $url = "/staff/legal-requests/{$request->public_id}";

    $this->from($url)->post("{$url}/close", ['outcome' => 'answered', 'response_summary' => 'Done']);
    expect(staffErrorsOn($url))->toHaveKey('response_summary');
    $this->post("{$url}/close", ['outcome' => 'answered', 'response_summary' => 'Records preserved; confirmed to the OIC by letter on 7 December.'])->assertRedirect($url);
    expect($request->refresh()->status)->toBe(LegalRequestStatus::Answered)
        ->and($request->handled_by)->toBe($staff->id)
        ->and(AuditEntry::query()->where('action', 'trust.legal.answered')->sole()->reason)->toBe('Records preserved; confirmed to the OIC by letter on 7 December.')
        // The hold outlasts the answer: the authority may come back.
        ->and($request->holding())->toBeTrue();

    // A closed request takes no more steps.
    $this->post("{$url}/targets", ['type' => 'ad', 'reference' => $this->ad->public_id])->assertRedirect($url);
    expect(flashedOn($url))->toBe(['tone' => 'error', 'message' => 'This request has already been answered or refused.']);

    $this->travel(7)->years();
    $this->artisan('retention:run')->assertSuccessful();
    expect(LegalRequest::query()->count())->toBe(1);
    $this->travel(2)->days();
    $this->artisan('retention:run')->assertSuccessful();
    expect(LegalRequest::query()->count())->toBe(0)
        ->and(LegalRequestTarget::query()->count())->toBe(0);
});
