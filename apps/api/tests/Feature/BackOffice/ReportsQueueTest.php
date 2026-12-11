<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Trust\Models\Report;
use App\Shared\Audit\AuditEntry;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The reports screens (K-4-08, TRS-01): staff who handle reports see what members reported, read
 * the conversation or open the ad, look at the member reported, and decide. Opening a report is
 * audited, since it shows private messages; nothing here changes what anyone wrote.
 */
function reportAs(string $target, string $id, string $reason, ?string $details = null): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => $target, 'id' => $id, 'reason' => $reason, 'details' => $details]);
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.']);
    $this->ad = chatAd($this->seller);

    actAs('+94770000001');
    $this->conversation = startChat($this->ad, 'Is it still available?')->json('data.id');
    actAs('+94771234567');
    chatSend($this->conversation, 'Yes. Send 5000 first to hold it, then come.')->assertCreated();
    actAs('+94770000001');
    $this->reference = reportAs('conversation', $this->conversation, 'advance_payment', 'He wants money before I see the car.')->assertCreated()->json('data.id');
    app('auth')->forgetGuards();
});

it('shows the reports waiting to staff who handle reports, and to no one else', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/moderation/reports')->assertForbidden();
    $this->get("/staff/moderation/reports/{$this->reference}")->assertForbidden();
    $this->get('/staff/moderation')->assertInertia(fn (Page $page) => $page->where('other.reports', null));

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/moderation')->assertInertia(fn (Page $page) => $page->where('other.reports.count', 1)->where('other.reports.url', '/staff/moderation/reports'));
    $this->get('/staff/moderation/reports')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Reports')
        ->where('reports.total', 1)
        ->where('reports.rows.0.id', $this->reference)
        ->where('reports.rows.0.target', 'conversation')
        ->where('reports.rows.0.about', 'Toyota Axio 2017')
        ->where('reports.rows.0.member', 'Chathura P.')
        ->where('reports.rows.0.reasons', ['Asked me to pay before I saw the item'])
        ->where('reports.rows.0.severe', true)
        ->where('reports.rows.0.url', "/staff/moderation/reports/{$this->reference}")
        ->where('targets', ['conversation', 'ad', 'member']));
});

it('shows the conversation as written with the member reported, and records each opening', function (): void {
    $moderator = signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get("/staff/moderation/reports/{$this->reference}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Report')
        ->where('report.target', 'conversation')
        ->where('report.open', true)
        ->where('report.reports.0.reason', 'Asked me to pay before I saw the item')
        ->where('report.reports.0.details', 'He wants money before I see the car.')
        ->where('report.reports.0.details_lang', 'en')
        ->where('report.reports.0.status', 'open')
        ->where('conversation.title', 'Toyota Axio 2017')
        ->where('conversation.ad_url', "/staff/moderation/{$this->ad->public_id}")
        ->where('conversation.messages.0.text', 'Is it still available?')
        ->where('conversation.messages.0.by_member', false)
        ->where('conversation.messages.1.text', 'Yes. Send 5000 first to hold it, then come.')
        ->where('conversation.messages.1.by_member', true)
        ->where('conversation.messages.1.name', 'Chathura P.')
        ->where('conversation.cut', false)
        ->where('subject.name', 'Chathura P.')
        ->where('subject.url', "/staff/members/{$this->seller->public_id}")
        ->where('subject.strikes', 0)
        ->where('subject.against', ['open' => 1, 'year' => 1, 'actioned' => 0])
        ->where('ad', null)
        ->where('can.decide', true)
        ->where('can.remove', false));

    expect(AuditEntry::query()->where('action', 'trust.report.viewed')->where('actor_id', $moderator->id)->where('subject_id', $this->reference)->count())->toBe(1);
});

it('marks the one message a report points at, and shows it first when it is older than the latest (K-4-08)', function (): void {
    actAs('+94770000001');
    $messages = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$this->conversation}")->json('data.messages');
    $theirs = (string) collect($messages)->firstWhere('from_me', false)['id'];
    reportAs('conversation', $this->conversation, 'advance_payment');
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'conversation', 'id' => $this->conversation, 'reason' => 'advance_payment', 'message' => $theirs])->assertCreated();
    app('auth')->forgetGuards();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get("/staff/moderation/reports/{$this->reference}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('report.reports.0.message', $theirs)
        ->where('conversation.messages.0.reported', false)
        ->where('conversation.messages.1.id', $theirs)
        ->where('conversation.messages.1.reported', true)
        ->where('conversation.earlier', []));
});

it('records action taken under a rule from the screen, and does not decide twice', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $url = "/staff/moderation/reports/{$this->reference}";

    $this->post("{$url}/action", ['rule_code' => '', 'note' => 'Warned on his page.'])->assertRedirect();
    expect(staffErrorsOn($url))->toHaveKey('rule_code');

    $this->post("{$url}/action", ['rule_code' => 'F02', 'note' => 'Warned on his page.'])->assertRedirect('/staff/moderation/reports');
    expect(flashedOn('/staff/moderation/reports'))->toBe(['tone' => 'success', 'message' => 'Closed one report: action taken.'])
        ->and(Report::query()->sole()->only(['status', 'rule_code', 'outcome_note']))->toBe(['status' => 'actioned', 'rule_code' => 'F02', 'outcome_note' => 'Warned on his page.']);

    $this->post("{$url}/dismiss", ['note' => ''])->assertRedirect($url);
    expect(flashedOn($url))->toBe(['tone' => 'error', 'message' => 'These reports have already been decided.']);
    $this->get($url)->assertInertia(fn (Page $page) => $page->where('report.reports.0.status', 'actioned')->where('report.reports.0.rule_code', 'F02')->where('can.decide', false));
});

it('shows a member reported from their profile, with their record (K-2-13)', function (): void {
    actAs('+94770000002');
    $reference = reportAs('member', $this->seller->public_id, 'impersonation')->assertCreated()->json('data.id');
    app('auth')->forgetGuards();
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get('/staff/moderation/reports?filter[target]=member')->assertInertia(fn (Page $page) => $page
        ->where('reports.total', 1)
        ->where('reports.rows.0.target', 'member')
        ->where('reports.rows.0.about', 'Chathura P.')
        ->where('reports.rows.0.reasons', ['Pretends to be someone else, a business, or Marketeka']));
    $this->get("/staff/moderation/reports/{$reference}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('report.target', 'member')
        ->where('conversation', null)
        ->where('ad', null)
        ->where('subject.name', 'Chathura P.')
        // The conversation's report is about the same member: it counts against them too.
        ->where('subject.against.open', 2)
        ->where('can.remove', false));
});

it('removes a reported ad from the screen, with a rule and a sentence for the seller', function (): void {
    actAs('+94770000002');
    $reference = reportAs('ad', $this->ad->public_id, 'stolen_or_fake')->assertCreated()->json('data.id');
    app('auth')->forgetGuards();
    signInAsStaff(staffMember(StaffRole::Moderator));
    $url = "/staff/moderation/reports/{$reference}";

    $this->get($url)->assertInertia(fn (Page $page) => $page
        ->where('report.target', 'ad')
        ->where('conversation', null)
        ->where('ad', ['title' => 'Toyota Axio 2017', 'status' => 'live', 'url' => "/staff/moderation/{$this->ad->public_id}"])
        ->where('report.reports.0.reason', 'Stolen or fake goods')
        ->where('can.remove', true));

    $this->post("{$url}/remove", ['rule_code' => 'C01', 'reason' => 'It is in the wrong category here.'])->assertRedirect();
    expect(staffErrorsOn($url))->toHaveKey('rule_code')
        ->and($this->ad->refresh()->status)->toBe(ListingStatus::Live);

    $this->post("{$url}/remove", ['rule_code' => 'P05', 'reason' => 'Stolen goods may not be sold here.'])->assertRedirect('/staff/moderation/reports');
    expect(flashedOn('/staff/moderation/reports')['message'] ?? null)->toBe('The ad was removed and one report closed.')
        ->and($this->ad->refresh()->status)->toBe(ListingStatus::Removed)
        ->and(Report::query()->where('public_id', $reference)->value('status'))->toBe('actioned')
        // The conversation's report is another case, still waiting.
        ->and(Report::query()->where('public_id', $this->reference)->value('status'))->toBe('open');
});
