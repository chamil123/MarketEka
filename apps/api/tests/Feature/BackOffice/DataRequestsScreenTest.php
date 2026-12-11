<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditEntry;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The data-request tracker (K-4-18; 09 §6): super administrators see every request, open ones
 * first by due date; enter one that came by email or letter, saying how; and download a copy to
 * hand over, with a reason. Each step is audited.
 */
beforeEach(function (): void {
    Storage::fake('local');
    $this->member = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Kasun Silva', 'locale' => Locale::Tamil]);
});

it('is for super administrators only', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/data-requests')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $this->get('/staff/data-requests')->assertOk()->assertInertia(fn (Page $page) => $page->component('privacy/Index')->where('erase_days', 30));
});

it('lists open requests first, by due date, and marks the overdue', function (): void {
    $requests = app(DataRequests::class);
    $other = User::factory()->withPhone('+94777654321')->create();
    $done = $requests->export($other->id, Locale::English, Actor::user($other->id));
    $this->travel(1)->days();
    $closing = $requests->close($this->member->id, Locale::English, Actor::user($this->member->id));
    $late = DataRequest::query()->create([
        'user_id' => $other->id, 'type' => 'export', 'status' => 'open', 'locale' => 'en', 'source' => 'staff', 'due_at' => now()->subDay(),
    ]);

    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $this->get('/staff/data-requests')->assertInertia(fn (Page $page) => $page
        ->where('requests.total', 3)
        ->where('requests.rows.0.id', $late->public_id)
        ->where('requests.rows.0.overdue', true)
        ->where('requests.rows.1.id', $closing->public_id)
        ->where('requests.rows.1.member_name', 'Kasun Silva')
        ->where('requests.rows.1.overdue', false)
        ->where('requests.rows.2.id', $done->public_id)
        ->where('requests.rows.2.status', 'done'));
    $this->get('/staff/data-requests?filter[type]=deletion')->assertInertia(fn (Page $page) => $page->where('requests.total', 1));
});

it('enters a request that came by email, with how it came, in the member\'s language', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));

    $this->from('/staff/data-requests')->post('/staff/data-requests', ['member' => $this->member->public_id, 'type' => 'export', 'reason' => 'short'])->assertRedirect('/staff/data-requests');
    expect(staffErrorsOn('/staff/data-requests'))->toHaveKey('reason');
    $this->from('/staff/data-requests')->post('/staff/data-requests', ['member' => '01JNOTAMEMBER0000000000000', 'type' => 'export', 'reason' => 'By email from their own address.']);
    expect(staffErrorsOn('/staff/data-requests'))->toHaveKey('member')
        ->and(DataRequest::query()->count())->toBe(0);

    $this->post('/staff/data-requests', ['member' => $this->member->public_id, 'type' => 'export', 'reason' => 'By email from their own address.'])->assertRedirect();
    $copy = DataRequest::query()->sole();
    expect($copy->source)->toBe('staff')
        ->and($copy->staff_id)->toBe($staff->id)
        ->and($copy->locale)->toBe(Locale::Tamil)
        ->and($copy->ready())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'privacy.export.requested')->sole()->reason)->toBe('By email from their own address.');

    $this->get("/staff/data-requests/{$copy->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('privacy/Show')
        ->where('request.ready', true)
        ->where('request.note', 'By email from their own address.'));
});

it('closes an account on a member\'s request, once', function (): void {
    signInAsStaff(staffMember(StaffRole::SuperAdministrator));

    $this->post('/staff/data-requests', ['member' => $this->member->public_id, 'type' => 'deletion', 'reason' => 'Letter signed by the member, number checked by a call.'])->assertRedirect();
    expect($this->member->refresh()->status)->toBe(MemberStatus::Deleted);

    $this->post('/staff/data-requests', ['member' => $this->member->public_id, 'type' => 'deletion', 'reason' => 'Letter signed by the member, sent again.'])
        ->assertRedirect('/staff/data-requests');
    expect(flashedOn('/staff/data-requests')['tone'] ?? null)->toBe('error')
        ->and(DataRequest::query()->count())->toBe(1);
});

it('downloads a copy only with a reason, by a link that lasts minutes, and records it', function (): void {
    $copy = app(DataRequests::class)->export($this->member->id, Locale::English, Actor::user($this->member->id));
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));

    $this->from("/staff/data-requests/{$copy->public_id}")->post("/staff/data-requests/{$copy->public_id}/download", ['reason' => '']);
    expect(staffErrorsOn("/staff/data-requests/{$copy->public_id}"))->toHaveKey('reason')
        ->and(AuditEntry::query()->where('action', 'privacy.export.downloaded')->count())->toBe(0);
    $this->get("/staff/data-requests/{$copy->public_id}/file")->assertForbidden();

    $response = $this->withHeaders(['X-Inertia' => 'true'])->post("/staff/data-requests/{$copy->public_id}/download", ['reason' => 'To hand over at the office, ID card seen.']);
    $response->assertStatus(409);
    $link = (string) $response->headers->get('X-Inertia-Location');
    expect($link)->toContain('/staff/data-requests/'.$copy->public_id.'/file?expires=');

    // The browser follows the link as an ordinary request.
    $this->flushHeaders()->get($link)->assertOk()->assertHeader('Content-Type', 'application/zip');
    $entry = AuditEntry::query()->where('action', 'privacy.export.downloaded')->sole();
    expect($entry->reason)->toBe('To hand over at the office, ID card seen.')
        ->and($entry->actor_id)->toBe($staff->id);

    $this->travel(6)->minutes();
    $this->get($link)->assertForbidden();
});
