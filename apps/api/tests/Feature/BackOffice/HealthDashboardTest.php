<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Inertia;

/**
 * The marketplace health dashboard (K-4-22, ADM-08): each module's figures over the last 24 hours,
 * 7 days or 30 days, beside the period before, against 08 §2's targets. For administrators.
 */

/**
 * The figures as the dashboard shows them, by key.
 *
 * @return array<string, array<string, mixed>>
 */
function healthFigures(string $period = '7d'): array
{
    $figures = [];
    test()->get("/staff/health?period={$period}")->assertOk()->assertInertia(function (Inertia $page) use (&$figures): void {
        foreach ($page->toArray()['props']['sections'] as $section) {
            foreach ($section['figures'] as $figure) {
                $figures[$figure['key']] = $figure;
            }
        }
    });

    return $figures;
}

function statusChange(int $listingId, ?ListingStatus $from, ListingStatus $to, CarbonImmutable $at): void
{
    DB::table('listing_status_history')->insert([
        'listing_id' => $listingId, 'from_status' => $from?->value, 'to_status' => $to->value,
        'actor_type' => 'member', 'actor_id' => null, 'created_at' => $at,
    ]);
}

function decision(string $outcome, ?int $staffId, ?string $rule, ?int $seconds, CarbonImmutable $at): int
{
    return DB::table('moderation_decisions')->insertGetId([
        'listing_id' => 1, 'seller_id' => 1, 'queue' => 'standard', 'decision' => $outcome, 'rule_code' => $rule,
        'staff_id' => $staffId, 'risk_signals' => '[]', 'seconds_in_queue' => $seconds, 'created_at' => $at,
    ]);
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 06:00:00', 'UTC'));
    config(['staff.session.idle_minutes' => 60 * 24 * 60]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('shows the dashboard to administrators only, by sections, for three periods', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/health')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/health?period=forever')->assertOk()->assertInertia(fn (Inertia $page) => $page
        ->component('health/Index')
        ->where('period', '7d')
        ->where('periods', fn ($periods) => collect($periods)->pluck('key')->all() === ['24h', '7d', '30d'])
        ->where('sections', fn ($sections) => collect($sections)->pluck('key')->all() === ['ads', 'review', 'appeals', 'reports', 'members', 'contacts', 'search', 'operations', 'experience'])
        ->where('sections.1.figures.6', fn ($figure) => $figure['key'] === 'review.median_minutes' && $figure['label'] === 'Usual review time' && $figure['target'] === ['max' => 30])
        ->where('t.health.periods.24h', 'Last 24 hours'));
});

it('measures review, appeals and reports over the period, beside the period before', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $now = CarbonImmutable::now();
    $staff = staffMember(StaffRole::Moderator)->id;

    // This week: three staff decisions (10, 30 and 50 minutes), and one by the rules, which waited for nobody.
    decision('approve', $staff, null, 600, $now->subHours(20));
    decision('return', $staff, 'C04', 1800, $now->subDays(2));
    decision('remove', $staff, 'P01', 3000, $now->subDays(3));
    decision('approve', null, null, 5, $now->subDays(1));
    // The week before: one slow approval.
    decision('approve', $staff, null, 7200, $now->subDays(9));

    foreach ([['overturned', 1], ['upheld', 2], ['open', null]] as [$status, $daysAgo]) {
        DB::table('appeals')->insert([
            'decision_id' => decision('remove', $staff, 'P01', 60, $now->subDays(20)), 'listing_id' => 1, 'user_id' => 1, 'original_staff_id' => $staff,
            'text' => 'Please look again.', 'status' => $status, 'created_at' => $now->subDays(3), 'decided_at' => $daysAgo === null ? null : $now->subDays($daysAgo),
        ]);
    }
    foreach ([['actioned', 1], ['open', null]] as [$status, $daysAgo]) {
        DB::table('reports')->insert([
            'public_id' => (string) Str::ulid(), 'reporter_id' => 1, 'target_type' => 'listing', 'target_id' => 1, 'subject_id' => 2, 'reason' => 'scam',
            'status' => $status, 'handled_at' => $daysAgo === null ? null : $now->subDays($daysAgo), 'created_at' => $now->subDays(2), 'updated_at' => $now,
        ]);
    }

    $figures = healthFigures('7d');

    expect($figures['review.decisions']['value'])->toBe(3)
        ->and($figures['review.median_minutes']['value'])->toEqual(30)
        ->and($figures['review.median_minutes']['previous'])->toEqual(120)
        ->and($figures['review.median_minutes']['met'])->toBeTrue()
        ->and($figures['review.p90_minutes']['value'])->toEqual(50)
        ->and($figures['review.returned']['value'])->toBe(1)
        ->and($figures['review.removed']['value'])->toBe(1)
        ->and($figures['review.with_rule_share']['value'])->toEqual(1)
        ->and($figures['review.with_rule_share']['met'])->toBeTrue()
        ->and($figures['appeals.opened']['value'])->toBe(3)
        ->and($figures['appeals.decided']['value'])->toBe(2)
        ->and($figures['appeals.overturned_share']['value'])->toEqual(0.5)
        ->and($figures['appeals.overturned_share']['met'])->toBeFalse()
        ->and($figures['appeals.waiting']['value'])->toBe(1)
        ->and($figures['appeals.waiting']['now'])->toBeTrue()
        ->and($figures['appeals.waiting']['previous'])->toBeNull()
        ->and($figures['reports.new']['value'])->toBe(2)
        ->and($figures['reports.handled']['value'])->toBe(1)
        ->and($figures['reports.actioned_share']['value'])->toEqual(1)
        ->and($figures['reports.waiting']['value'])->toBe(1);

    // Over 24 hours, only the approval 20 hours ago counts.
    expect(healthFigures('24h')['review.decisions']['value'])->toBe(1);
});

it('counts the ads the risk rules held, and how many of them staff found fine (MODERATION.md §7)', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $now = CarbonImmutable::now();
    $staff = staffMember(StaffRole::Moderator)->id;
    $held = json_encode([['rule' => 'screening_term', 'rule_code' => 'P01']]);

    // Held this week: two approved, one removed. Not held: one approval. Held, but approved by nobody: left out.
    foreach (['approve', 'approve', 'remove'] as $i => $outcome) {
        DB::table('moderation_decisions')->where('id', decision($outcome, $staff, $outcome === 'remove' ? 'P01' : null, 60, $now->subDays($i + 1)))->update(['risk_signals' => $held]);
    }
    decision('approve', $staff, null, 60, $now->subDays(1));
    DB::table('moderation_decisions')->where('id', decision('approve', null, null, 5, $now->subDays(1)))->update(['risk_signals' => $held]);

    $figures = healthFigures('7d');

    expect($figures['review.held']['value'])->toBe(3)
        ->and(round((float) $figures['review.held_fine_share']['value'], 3))->toBe(0.667)
        ->and($figures['review.held']['label'])->toBe('Ads the risk rules held');
});

it('counts new members, sign-in codes and searches that found nothing', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $now = CarbonImmutable::now();
    $before = User::query()->count();
    User::factory()->count(2)->create(['created_at' => $now->subDays(2)]);
    User::factory()->create(['created_at' => $now->subDays(10)]);

    foreach ([['whatsapp', true], ['whatsapp', true], ['whatsapp', false], ['sms', true], [null, false]] as [$channel, $used]) {
        DB::table('otp_challenges')->insert([
            'destination_hash' => str_repeat('a', 64), 'channel' => $channel, 'code_hash' => str_repeat('b', 64), 'purpose' => 'sign_in',
            'expires_at' => $now->subDays(1)->addMinutes(5), 'consumed_at' => $used ? $now->subDays(1) : null, 'created_at' => $now->subDays(1),
        ]);
    }
    DB::table('search_query_counts')->insert([
        ['market_id' => 1, 'day' => $now->toDateString(), 'query_key' => 'axio', 'text' => 'axio', 'script' => 'latn', 'searches' => 8, 'found' => 6, 'created_at' => $now, 'updated_at' => $now],
        ['market_id' => 1, 'day' => $now->subDays(3)->toDateString(), 'query_key' => 'hovercraft', 'text' => 'hovercraft', 'script' => 'latn', 'searches' => 2, 'found' => 0, 'created_at' => $now, 'updated_at' => $now],
    ]);

    $figures = healthFigures('7d');

    expect($figures['members.joined']['value'])->toBe(2)
        ->and($figures['members.joined']['previous'])->toBe(1)
        ->and($figures['codes.sent']['value'])->toBe(4)
        ->and($figures['codes.not_sent']['value'])->toBe(1)
        ->and($figures['codes.not_sent']['met'])->toBeFalse()
        ->and($figures['codes.used_share']['value'])->toEqual(0.75)
        ->and($figures['codes.whatsapp_share']['value'])->toEqual(0.75)
        ->and($figures['search.searches']['value'])->toBe(10)
        ->and($figures['search.zero_share']['value'])->toEqual(0.4)
        ->and($figures['contacts.conversations']['value'])->toBe(0)
        ->and($figures['contacts.answered_share']['value'])->toBeNull();
    expect(User::query()->count())->toBe($before + 3);

    // Codes are kept 30 days: the 30 days before the last 30 have no code figures.
    $month = healthFigures('30d');
    expect($month['codes.sent']['value'])->toBe(4)
        ->and($month['codes.sent']['previous'])->toBeNull();
});

it('shows the review queue as it stands, and the ads that got a response within 7 days', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $now = CarbonImmutable::now();
    $seller = User::factory()->create();
    $ad = fn (ListingStatus $status, ?string $queue = null): Listing => Listing::factory()->status($status)->create(['user_id' => $seller->id, 'review_queue' => $queue]);

    // Waiting: one held, one not looked at yet (it waits with the held ones), one new seller's.
    foreach ([['high_risk', 95], [null, 20], ['new_seller', 5]] as [$queue, $minutes]) {
        $waiting = $ad(ListingStatus::PendingReview, $queue);
        statusChange($waiting->id, ListingStatus::Draft, ListingStatus::PendingReview, $now->subMinutes($minutes));
    }
    // Two ads first live 9 days ago: one got a chat on its second day, the other nothing.
    $answered = $ad(ListingStatus::Live);
    $quiet = $ad(ListingStatus::Live);
    foreach ([$answered, $quiet] as $live) {
        statusChange($live->id, ListingStatus::PendingReview, ListingStatus::Live, $now->subDays(9));
    }
    DB::table('listing_daily_stats')->insert(['listing_id' => $answered->id, 'date' => $now->subDays(8)->toDateString(), 'chats' => 1]);

    $figures = healthFigures('7d');

    expect($figures['queue.waiting']['value'])->toBe(3)
        ->and($figures['queue.high_risk']['value'])->toBe(2)
        ->and($figures['queue.new_seller']['value'])->toBe(1)
        ->and($figures['queue.standard']['value'])->toBe(0)
        ->and($figures['queue.oldest_minutes']['value'])->toBe(95)
        ->and($figures['queue.oldest_minutes']['met'])->toBeFalse()
        ->and($figures['ads.live']['value'])->toBe(Listing::query()->where('status', 'live')->count())
        ->and($figures['ads.submitted']['value'])->toBe(3)
        ->and($figures['ads.responded_share']['value'])->toEqual(0.5)
        ->and($figures['ads.responded_share']['met'])->toBeTrue();
});

it('shows the changes waiting for search and how far search is behind the ads (K-3-02)', function (): void {
    $seller = User::factory()->create();
    foreach ([7, 2] as $minutes) {
        $listing = Listing::factory()->status(ListingStatus::Live)->create(['user_id' => $seller->id]);
        DB::table('search_index_queue')->updateOrInsert(['listing_id' => $listing->id], ['token' => (string) $minutes, 'changed_at' => now()->subMinutes($minutes)]);
    }

    signInAsStaff(staffMember(StaffRole::Administrator));
    $figures = healthFigures('24h');

    expect($figures['search.waiting']['value'])->toBe(2)
        ->and($figures['search.lag_minutes']['value'])->toEqual(7.0)
        ->and($figures['search.lag_minutes']['met'])->toBeFalse();
});
