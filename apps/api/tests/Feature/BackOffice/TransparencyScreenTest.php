<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Trust\Contracts\TransparencyFigures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The figures for the transparency note (K-5-19, TRS-13): what moderation did in a calendar year
 * of market time, as counts, with returns and removals by rule. Counts only; for administrators.
 */

/** A staff decision on an ad (null staff: the risk rules). */
function transparencyDecision(string $outcome, ?int $staffId, ?string $rule, string $at): void
{
    DB::table('moderation_decisions')->insert([
        'listing_id' => 1, 'seller_id' => 1, 'queue' => 'standard', 'decision' => $outcome, 'rule_code' => $rule,
        'staff_id' => $staffId, 'risk_signals' => '[]', 'seconds_in_queue' => 600, 'created_at' => CarbonImmutable::parse($at, 'UTC'),
    ]);
}

/**
 * The page's sections as key => row key => value.
 *
 * @return array<string, array<string, int|float|null>>
 */
function transparencyRows(Page $page): array
{
    $rows = [];
    foreach ($page->toArray()['props']['sections'] as $section) {
        foreach ($section['rows'] as $row) {
            $rows[$section['key']][$row['key']] = $row['value'];
        }
    }

    return $rows;
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));
    config(['staff.session.idle_minutes' => 60 * 24 * 60 * 400]);
    Cache::flush();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('counts a year of staff decisions by outcome and by rule, in market time', function (): void {
    $staff = staffMember(StaffRole::Administrator);
    // 2026, as Sri Lanka's clock has it: its first minute is 18:30 UTC the evening before.
    transparencyDecision('approve', $staff->id, null, '2025-12-31 18:29:00'); // 2025 still
    transparencyDecision('approve', $staff->id, null, '2025-12-31 18:31:00');
    transparencyDecision('approve', $staff->id, null, '2026-06-01 05:00:00');
    transparencyDecision('approve', null, null, '2026-06-01 05:00:00'); // the risk rules, no person
    transparencyDecision('return', $staff->id, 'C01', '2026-06-02 05:00:00');
    transparencyDecision('return', $staff->id, 'C01', '2026-07-02 05:00:00');
    transparencyDecision('remove', $staff->id, 'C01', '2026-07-03 05:00:00');
    transparencyDecision('remove', $staff->id, 'P03', '2026-12-31 18:29:00');
    transparencyDecision('remove', $staff->id, 'P03', '2026-12-31 18:31:00'); // 2027 already

    $figures = app(TransparencyFigures::class)->over(CarbonImmutable::parse('2025-12-31 18:30:00', 'UTC'), CarbonImmutable::parse('2026-12-31 18:30:00', 'UTC'));
    expect($figures['decisions'])->toBe(['approved' => 2, 'returned' => 2, 'removed' => 2, 'by_rules' => 1])
        // the most used first
        ->and($figures['rules'])->toBe([['code' => 'C01', 'returned' => 2, 'removed' => 1], ['code' => 'P03', 'returned' => 0, 'removed' => 1]]);

    signInAsStaff($staff);
    $this->get('/staff/transparency?year=2026')->assertOk()->assertInertia(function (Page $page): void {
        $page->component('transparency/Index')
            ->where('year', 2026)
            ->where('partial', false)
            ->where('years.0.year', 2027)
            ->where('years.0.url', '/staff/transparency?year=2027')
            ->has('years', 5)
            ->where('rules.0.code', 'C01')
            ->where('rules.0.returned', 2)
            ->where('rules.0.removed', 1)
            ->where('rules.1.code', 'P03')
            // the rule's public title, not only its code
            ->where('rules.0.title', fn (string $title): bool => $title !== '' && $title !== 'C01');
        $rows = transparencyRows($page);
        expect($rows['decisions'])->toBe(['reviewed' => 6, 'approved' => 2, 'returned' => 2, 'removed' => 2, 'by_rules' => 1]);
    });

    // The year that is not over says so, and is the one shown when none or a wrong one is asked for.
    foreach (['', '?year=2027', '?year=2031', '?year=1999', '?year=abc'] as $query) {
        $this->get('/staff/transparency'.$query)->assertOk()->assertInertia(function (Page $page): void {
            $page->where('year', 2027)->where('partial', true);
            expect(transparencyRows($page)['decisions']['removed'])->toBe(1);
        });
    }
});

it('counts appeals, reports, account measures, requests from authorities and hidden reviews', function (): void {
    $staff = staffMember(StaffRole::Administrator);
    $at = CarbonImmutable::parse('2026-08-01 05:00:00', 'UTC');
    foreach ([['upheld', $at], ['upheld', $at], ['upheld', $at], ['overturned', $at], ['open', null]] as $i => [$status, $decided]) {
        DB::table('appeals')->insert([
            'decision_id' => $i + 1, 'listing_id' => 1, 'user_id' => 1, 'original_staff_id' => $staff->id, 'text' => 'Please look again.',
            'status' => $status, 'decided_at' => $decided, 'created_at' => $at,
        ]);
    }
    $report = static fn (string $status, ?CarbonImmutable $handled): array => [
        'public_id' => (string) Str::ulid(), 'reporter_id' => 1, 'target_type' => 'ad', 'target_id' => 1, 'subject_id' => 2, 'reason' => 'scam',
        'status' => $status, 'handled_at' => $handled, 'created_at' => $at, 'updated_at' => $at,
    ];
    foreach ([['actioned', $at], ['dismissed', $at], ['dismissed', $at], ['open', null]] as [$status, $handled]) {
        DB::table('reports')->insert($report($status, $handled));
    }
    foreach (['warning', 'warning', 'suspension', 'ban'] as $type) {
        DB::table('sanctions')->insert(['user_id' => 1, 'type' => $type, 'starts_at' => $at, 'created_at' => $at, 'lifted_at' => $type === 'suspension' ? $at->addDay() : null]);
    }
    foreach (['disclosure', 'takedown', 'takedown'] as $kind) {
        DB::table('legal_requests')->insert([
            'public_id' => (string) Str::ulid(), 'kind' => $kind, 'authority' => 'Test authority', 'reference' => 'REF-1', 'received_via' => 'letter',
            'received_at' => $at, 'scope' => 'x', 'status' => 'open', 'due_at' => $at->addDays(14), 'staff_id' => $staff->id, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    signInAsStaff($staff);
    $this->get('/staff/transparency?year=2026')->assertOk()->assertInertia(function (Page $page): void {
        $rows = transparencyRows($page);
        expect($rows['appeals'])->toBe(['opened' => 5, 'decided' => 4, 'upheld' => 3, 'overturned' => 1, 'overturned_share' => 0.25])
            ->and($rows['reports'])->toBe(['received' => 4, 'actioned' => 1, 'dismissed' => 2])
            ->and($rows['accounts'])->toBe(['warning' => 2, 'posting_block' => 0, 'suspension' => 1, 'ban' => 1, 'lifted' => 1])
            ->and($rows['legal'])->toBe(['disclosure' => 1, 'takedown' => 2, 'preservation' => 0, 'total' => 3])
            ->and($rows['reviews'])->toBe(['hidden' => 0])
            ->and($rows['ads'])->toBe(['submitted' => 0, 'published' => 0]);
    });

    // A year with nothing: zeros, and a share that cannot be given.
    $this->get('/staff/transparency?year=2025')->assertOk()->assertInertia(function (Page $page): void {
        $page->where('rules', []);
        expect(transparencyRows($page)['appeals'])->toBe(['opened' => 0, 'decided' => 0, 'upheld' => 0, 'overturned' => 0, 'overturned_share' => null]);
    });
});

it('names every figure in three languages and keeps the screen to those who see the health dashboard', function (): void {
    foreach (['en', 'si', 'ta'] as $locale) {
        app()->setLocale($locale);
        $text = (array) trans('backoffice::transparency');
        expect(array_keys($text['rows']))->toBe(array_keys($text['sections']))
            ->and(trans('backoffice::ui.nav.transparency'))->not->toBe('backoffice::ui.nav.transparency');
        foreach ((array) trans('backoffice::transparency', [], 'en')['rows'] as $section => $rows) {
            expect(array_keys($text['rows'][$section]))->toBe(array_keys($rows));
        }
    }
    app()->setLocale('en');

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/transparency')->assertForbidden();
    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/transparency')->assertOk();
});
