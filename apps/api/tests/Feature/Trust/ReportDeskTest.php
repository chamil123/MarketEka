<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Trust\Contracts\ReportDesk;
use App\Modules\Trust\Events\ReportClosed;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Report;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * The reports queue (K-4-08, TRS-01; data/policy MODERATION.md §2): open reports read by the thing
 * reported and the member it is about, severe reasons first, then the longest waiting. A decision
 * closes every open report of the case, is audited once, and each reporter hears whether action
 * was taken, never what.
 */
function reportOn(string $target, int $targetId, int $subject, string $reason, CarbonImmutable $at, string $status = 'open'): Report
{
    return Report::query()->create([
        'reporter_id' => User::factory()->create()->id, 'target_type' => $target, 'target_id' => $targetId, 'subject_id' => $subject,
        'reason' => $reason, 'status' => $status, 'created_at' => $at, 'updated_at' => $at,
    ]);
}

beforeEach(function (): void {
    $this->desk = app(ReportDesk::class);
    $this->moderator = staffMember(StaffRole::Moderator);
});

it('lists one row for each thing reported, severe first, then the longest waiting', function (): void {
    $now = CarbonImmutable::now();
    reportOn('conversation', 11, 5, 'spam', $now->subDays(3));
    $first = reportOn('ad', 22, 6, 'wrong_details', $now->subDays(2));
    $second = reportOn('ad', 22, 6, 'prohibited', $now->subHour());
    reportOn('conversation', 33, 7, 'scam', $now->subDay(), status: 'dismissed');
    reportOn('conversation', 44, 8, 'harassment', $now->subHours(5));
    // Both sides of one conversation reported each other: two cases.
    reportOn('conversation', 11, 9, 'other', $now->subMinutes(10));

    $rows = $this->desk->waitingList(new TableQuery(sort: 'priority'))->toArray()['rows'];

    expect(array_map(static fn (array $row): string => $row['target'].$row['target_id'].'/'.$row['subject_id'], $rows))->toBe(['ad22/6', 'conversation44/8', 'conversation11/5', 'conversation11/9'])
        ->and($rows[0])->toMatchArray(['reports' => 2, 'severe' => true, 'reasons' => ['prohibited', 'wrong_details'], 'first_at' => $now->subDays(2)->toIso8601ZuluString()])
        ->and($rows[0]['id'])->toBeIn([$first->public_id, $second->public_id])
        ->and($rows[2]['severe'])->toBeFalse()
        ->and($this->desk->waiting())->toBe(4)
        ->and($this->desk->waitingList(new TableQuery(filters: ['target' => 'ad']))->toArray()['total'])->toBe(1);
});

it('closes every open report of the case at once, audits it once, and tells each reporter', function (): void {
    Event::fake([ReportClosed::class]);
    $now = CarbonImmutable::now();
    $older = reportOn('ad', 22, 6, 'scam', $now->subMonth(), status: 'dismissed');
    $one = reportOn('ad', 22, 6, 'scam', $now->subDay());
    $two = reportOn('ad', 22, 6, 'wrong_details', $now->subHour());
    $elsewhere = reportOn('ad', 23, 6, 'scam', $now->subHour());

    expect($this->desk->dismiss($two->public_id, $this->moderator->id, '  The photos match the model; nothing wrong.  '))->toBe(2);

    expect($one->refresh()->only(['status', 'handled_by', 'outcome_note', 'rule_code']))->toBe(['status' => 'dismissed', 'handled_by' => $this->moderator->id, 'outcome_note' => 'The photos match the model; nothing wrong.', 'rule_code' => null])
        ->and($two->refresh()->status)->toBe('dismissed')
        ->and($older->refresh()->handled_by)->toBeNull()
        ->and($elsewhere->refresh()->status)->toBe('open');
    $audit = AuditEntry::query()->where('action', 'trust.report.dismissed')->sole();
    expect($audit->subject_id)->toBe($two->public_id)
        ->and($audit->reason)->toBe('The photos match the model; nothing wrong.')
        ->and($audit->after)->toBe(['status' => 'dismissed', 'reports' => 2]);
    Event::assertDispatchedTimes(ReportClosed::class, 2);
    Event::assertDispatched(ReportClosed::class, static fn (ReportClosed $e): bool => $e->reportPublicId === $one->public_id && $e->reporterId === $one->reporter_id && ! $e->actioned);

    expect(fn () => $this->desk->action($one->public_id, $this->moderator->id, 'F01', null))->toThrow(ApiException::class, 'trust::errors.report_decided');
});

it('acts under a published rule, and refuses a rule that does not exist or a note too long', function (): void {
    $report = reportOn('conversation', 11, 5, 'advance_payment', CarbonImmutable::now()->subHour());

    expect(fn () => $this->desk->action($report->public_id, $this->moderator->id, 'Z99', null))->toThrow(ValidationException::class)
        ->and(fn () => $this->desk->action($report->public_id, $this->moderator->id, 'F02', str_repeat('x', 1001)))->toThrow(ValidationException::class)
        ->and(fn () => $this->desk->dismiss('01M8FZX2RVG0TVW4JPENH73C27', $this->moderator->id, null))->toThrow(ApiException::class, 'errors.not_found');

    expect($this->desk->action($report->public_id, $this->moderator->id, ' f02 ', null))->toBe(1)
        ->and($report->refresh()->only(['status', 'rule_code', 'outcome_note']))->toBe(['status' => 'actioned', 'rule_code' => 'F02', 'outcome_note' => null])
        ->and($this->desk->against(5))->toBe(['open' => 0, 'year' => 1, 'actioned' => 1]);
});

it('removes a reported ad under a rule for what cannot be published, with its decision recorded', function (): void {
    $seller = User::factory()->create();
    $ad = chatAd($seller, ['title' => 'iPhone 13, no box']);
    $report = reportOn('ad', $ad->id, $seller->id, 'stolen_or_fake', CarbonImmutable::now()->subHour());
    $chat = reportOn('conversation', 11, $seller->id, 'scam', CarbonImmutable::now()->subHour());

    expect(fn () => $this->desk->removeAd($chat->public_id, $this->moderator->id, 'P05', 'Stolen phones may not be sold here.', null))->toThrow(ApiException::class, 'errors.not_found')
        ->and(fn () => $this->desk->removeAd($report->public_id, $this->moderator->id, 'C01', 'It is in the wrong category, sorry.', null))->toThrow(ValidationException::class)
        ->and($ad->refresh()->status)->toBe(ListingStatus::Live);

    expect($this->desk->removeAd($report->public_id, $this->moderator->id, 'P05', 'Stolen phones may not be sold here.', 'Two buyers said the IMEI is blocked.'))->toBe(1)
        ->and($ad->refresh()->status)->toBe(ListingStatus::Removed)
        ->and($report->refresh()->only(['status', 'rule_code', 'outcome_note']))->toBe(['status' => 'actioned', 'rule_code' => 'P05', 'outcome_note' => 'Two buyers said the IMEI is blocked.'])
        ->and(ModerationDecision::query()->where('listing_id', $ad->id)->sole()->only(['rule_code', 'note_to_seller', 'internal_note']))
        ->toBe(['rule_code' => 'P05', 'note_to_seller' => 'Stolen phones may not be sold here.', 'internal_note' => 'Two buyers said the IMEI is blocked.']);
});
