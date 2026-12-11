<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Trust\Contracts\ReportReason;
use App\Modules\Trust\Events\ReportFiled;
use App\Modules\Trust\Models\Report;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/**
 * Members' reports (TRS-01, FR-T1): the other side's conduct in one of their conversations
 * (K-4-07), or another member's ad (K-4-08), with a reason in their language and, for "something
 * else", their own words. One open report each; it waits for a moderator.
 */
beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.']);
    $this->ad = chatAd($this->seller);
});

function reportChat(string $conversation, string $reason, ?string $details = null): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'conversation', 'id' => $conversation, 'reason' => $reason, 'details' => $details]);
}

function reportAd(string $ad, string $reason, ?string $details = null): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'ad', 'id' => $ad, 'reason' => $reason, 'details' => $details]);
}

it('offers the reasons in the member\'s language, the police-warned scams first, each pointing to published rules', function (): void {
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'si'])->getJson('/api/v1/reports/reasons?target=conversation')->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonPath('data.0', ['key' => 'advance_payment', 'label' => 'භාණ්ඩය දැකීමට පෙර මුදල් ගෙවන්නැයි ඉල්ලුවා', 'needs_details' => false])
        ->assertJsonPath('data.7.key', 'other')
        ->assertJsonPath('data.7.needs_details', true);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/reports/reasons?target=message')->assertStatus(422);

    $codes = array_map(static fn ($rule): string => $rule->code, app(RuleCodes::class)->all());
    foreach (ReportReason::cases() as $reason) {
        expect($codes)->toContain(...($reason->ruleCodes() ?: [$codes[0]]));
    }
});

it('offers the reasons for an ad, worded for an ad, the scams first (K-4-08)', function (): void {
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'ta'])->getJson('/api/v1/reports/reasons?target=ad')->assertOk()
        ->assertJsonCount(9, 'data')
        ->assertJsonPath('data.0', ['key' => 'advance_payment', 'label' => 'பொருளைப் பார்க்கும் முன் பணம் கேட்கிறது', 'needs_details' => false])
        ->assertJsonPath('data.1.key', 'scam')
        ->assertJsonPath('data.2.key', 'prohibited')
        ->assertJsonPath('data.8.key', 'other');
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'en'])->getJson('/api/v1/reports/reasons?target=conversation')->assertJsonPath('data.0.label', 'Asked me to pay before I saw the item');
    test()->withHeaders(fromWebsite())->getJson('/api/v1/reports/reasons?target=ad')->assertJsonPath('data.0.label', 'Asks for payment before the item can be seen');

    expect(ReportReason::Prohibited->severe())->toBeTrue()
        ->and(ReportReason::WrongDetails->severe())->toBeFalse()
        ->and(ReportReason::Spam->severe())->toBeFalse();
});

it('reports another member\'s ad, never their own, nor one that is not on the site (K-4-08)', function (): void {
    Event::fake([ReportFiled::class]);
    $held = chatAd($this->seller, ['title' => 'Honda Fit 2014', 'status' => ListingStatus::PendingReview]);

    actAs('+94770000001');
    $reference = reportAd($this->ad->public_id, 'stolen_or_fake')->assertCreated()
        ->assertJsonPath('data.target', 'ad')
        ->assertJsonPath('data.reason', 'stolen_or_fake')
        ->json('data.id');
    reportAd($this->ad->public_id, 'harassment')->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['reason']]]);
    reportAd($held->public_id, 'scam')->assertNotFound();
    reportAd('01M8FZX2RVG0TVW4JPENH73C27', 'scam')->assertNotFound();

    actAs('+94771234567');
    reportAd($this->ad->public_id, 'scam')->assertStatus(409)
        ->assertJsonPath('error.code', 'report_own')
        ->assertJsonPath('error.message', 'You cannot report your own ad.');

    $row = Report::query()->sole();
    expect($row->only(['target_type', 'target_id', 'subject_id']))->toBe(['target_type' => 'ad', 'target_id' => $this->ad->id, 'subject_id' => $this->seller->id]);
    Event::assertDispatched(ReportFiled::class, fn (ReportFiled $e): bool => $e->reportPublicId === $reference && $e->targetPublicId === $this->ad->public_id);
});

it('reports a member from their profile, never oneself (K-2-13)', function (): void {
    Event::fake([ReportFiled::class]);
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'en'])->getJson('/api/v1/reports/reasons?target=member')->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('data.0', ['key' => 'scam', 'label' => 'Scams people, or tried to scam me', 'needs_details' => false])
        ->assertJsonPath('data.4.key', 'other');
    $member = fn (string $id, string $reason): TestResponse => test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'member', 'id' => $id, 'reason' => $reason]);

    actAs('+94770000001');
    $reference = $member($this->seller->public_id, 'impersonation')->assertCreated()->assertJsonPath('data.target', 'member')->json('data.id');
    $member($this->seller->public_id, 'advance_payment')->assertStatus(422);
    $member('01M8FZX2RVG0TVW4JPENH73C27', 'scam')->assertNotFound();

    actAs('+94771234567');
    $member($this->seller->public_id, 'scam')->assertStatus(409)->assertJsonPath('error.code', 'report_self')->assertJsonPath('error.message', 'You cannot report yourself.');

    expect(Report::query()->sole()->only(['target_type', 'target_id', 'subject_id']))->toBe(['target_type' => 'member', 'target_id' => $this->seller->id, 'subject_id' => $this->seller->id]);
    Event::assertDispatched(ReportFiled::class, fn (ReportFiled $e): bool => $e->reportPublicId === $reference && $e->targetPublicId === $this->seller->public_id);
});

it('files a report on the other side of the conversation, once while it is open', function (): void {
    Event::fake([ReportFiled::class]);
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs('+94771234567');
    $first = reportChat($id, 'advance_payment')->assertCreated()
        ->assertJsonPath('data.target', 'conversation')
        ->assertJsonPath('data.reason', 'advance_payment')
        ->assertJsonPath('data.status', 'open')
        ->json('data.id');
    // Again, with another reason: the report already open, and it does not count again.
    reportChat($id, 'spam')->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('data.reason', 'advance_payment');

    $row = Report::query()->sole();
    $buyer = User::query()->where('id', '!=', $this->seller->id)->value('id');
    expect($row->reporter_id)->toBe($this->seller->id)
        ->and($row->subject_id)->toBe($buyer)
        ->and($row->target_id)->toBe(Conversation::query()->value('id'))
        ->and($row->details)->toBeNull();
    Event::assertDispatchedTimes(ReportFiled::class, 1);
    Event::assertDispatched(ReportFiled::class, static fn (ReportFiled $e): bool => $e->subjectId === $buyer && $e->reason === 'advance_payment' && $e->reportPublicId === $first && $e->targetPublicId === $id);
});

it('asks for the member\'s own words for "something else", and keeps them as written', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    reportChat($id, 'other')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['fields' => ['details']]]);
    reportChat($id, 'other', 'Too short')->assertStatus(422)->assertJsonPath('error.fields.details.0', 'Please say what happened, in 10 to 1000 characters.');
    reportChat($id, 'scam', str_repeat('අ', 1001))->assertStatus(422)->assertJsonPath('error.fields.details.0', 'Please keep it to 1000 characters.');
    reportChat($id, 'other', "  He sent me a\n  photo of someone's ID card.  ")->assertCreated();

    expect(Report::query()->sole()->only(['details', 'details_script']))->toBe(['details' => "He sent me a\nphoto of someone's ID card.", 'details_script' => 'latn']);
});

it('reports only a conversation of the member, signed in, within the daily limit', function (): void {
    reportChat('01M8FZX2RVG0TVW4JPENH73C27', 'spam')->assertUnauthorized();

    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    reportChat($id, 'harassment')->assertCreated();

    actAs('+94770000002');
    reportChat($id, 'spam')->assertNotFound();
    reportChat($id, 'refund')->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['reason']]]);

    config(['limits.limits.reports' => [['max' => 1, 'per' => 86_400, 'by' => 'user']]]);
    $first = startChat($this->ad, 'Hello?')->json('data.id');
    $second = startChat(chatAd($this->seller, ['title' => 'Honda Fit 2014']), 'Hello?')->json('data.id');
    reportChat($first, 'spam')->assertCreated();
    reportChat($second, 'spam')->assertStatus(429)->assertJsonPath('error.message', fn (string $m): bool => str_starts_with($m, 'You have sent as many reports as you can for today.'));
});

it('reports one message the other person wrote, and a different message is another report (K-4-08)', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    $mine = (string) collect(test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}")->json('data.messages'))->last()['id'];

    actAs('+94771234567');
    $first = chatSend($id, 'Pay a deposit to my account first, then I will keep it for you.')->assertCreated()->json('data.id');
    $second = chatSend($id, 'Send the deposit today or someone else takes it.')->assertCreated()->json('data.id');

    actAs('+94770000001');
    $body = ['target' => 'conversation', 'id' => $id, 'reason' => 'advance_payment'];
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', [...$body, 'message' => $first])->assertCreated();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', [...$body, 'message' => $first])->assertOk();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', [...$body, 'message' => $second])->assertCreated();
    // Not one's own message, not one of another conversation, and only for a conversation.
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', [...$body, 'message' => $mine])->assertNotFound();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', [...$body, 'message' => '01M8FZX2RVG0TVW4JPENH73C27'])->assertNotFound();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'ad', 'id' => $this->ad->public_id, 'reason' => 'scam', 'message' => $first])
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['message']]]);

    expect(Report::query()->orderBy('id')->pluck('message_ref')->all())->toBe([$first, $second])
        ->and(Report::query()->pluck('subject_id')->unique()->all())->toBe([$this->seller->id]);
});
