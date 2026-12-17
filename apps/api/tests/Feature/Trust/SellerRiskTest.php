<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\MemberFacts;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\RiskBand;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Contracts\SellerRisk;
use App\Modules\Trust\Contracts\SellerRiskLine;
use App\Modules\Trust\Models\Report;
use App\Modules\Trust\Models\Sanction;
use Illuminate\Support\Facades\DB;

/**
 * The seller risk score (K-7-10, TRS-09): points from plain rules, 0 to 100, with every line that
 * counted. It is worked out when asked, stored nowhere, and acts on nothing: staff read it.
 */

/** The score as [score, band, factor => points]. */
function riskOf(User $member): array
{
    $score = app(SellerRisk::class)->of($member->id);

    return [$score->score, $score->band, array_column(array_map(static fn (SellerRiskLine $line): array => [$line->factor->value, $line->points], $score->lines), 1, 0)];
}

/** A report about the member that staff acted on. */
function upheldReport(User $about, string $target, int $targetId, int $daysAgo = 0): Report
{
    $at = now()->subDays($daysAgo);

    return Report::query()->create([
        'reporter_id' => User::factory()->create()->id, 'target_type' => $target, 'target_id' => $targetId, 'subject_id' => $about->id,
        'reason' => 'scam', 'status' => 'actioned', 'handled_by' => 1, 'handled_at' => $at, 'rule_code' => 'F02', 'created_at' => $at, 'updated_at' => $at,
    ]);
}

it('gives an established seller with a clean record no points', function (): void {
    expect(riskOf(establishedSeller()))->toBe([0, RiskBand::Low, []]);
});

it('counts a new account and one with no ad that has been live, and says so', function (): void {
    $member = User::factory()->create(['created_at' => now()->subDays(3)]);

    $score = app(SellerRisk::class)->of($member->id);

    expect(riskOf($member))->toBe([25, RiskBand::Low, ['new_account' => 15, 'no_ad_live_yet' => 10]])
        // The line carries what was counted: the account's age, and the period looked at.
        ->and([$score->lines[0]->count, $score->lines[0]->days])->toBe([3, 30])
        // A member who does not exist has no score to speak of.
        ->and(app(SellerRisk::class)->of(999_999)->lines)->toBe([]);
});

it('adds strikes, sanctions, warnings, upheld reports and held ads, and lists every line', function (): void {
    $seller = establishedSeller();
    $staff = staffMember(StaffRole::Administrator);

    // Two ads removed under a major rule: two strikes. The risk rules found nothing in the first
    // and held the second (an earlier removal): one held ad.
    $first = sentForReview($seller, ['title' => 'Wrist watch']);
    app(Moderation::class)->remove($first->public_id, $staff->id, 'P06', 'Copies of branded goods are not allowed here.');
    $second = sentForReview($seller, ['title' => 'Leather handbag']);
    app(Moderation::class)->remove($second->public_id, $staff->id, 'P06', 'Copies of branded goods are not allowed here.');

    app(Sanctions::class)->warn($seller->id, $staff->id, 'F01', 'Asked a buyer for an advance before viewing.');
    app(Sanctions::class)->suspend($seller->id, $staff->id, 'F01', 'Asked three buyers for an advance before viewing.', 7);
    // A ban a staff member lifted was a mistake undone: it does not count.
    app(Sanctions::class)->ban($seller->id, $staff->id, 'F01', 'Banned the wrong account by mistake.');
    app(Sanctions::class)->lift(Sanction::query()->where('user_id', $seller->id)->where('type', 'ban')->sole()->id, $staff->id, 'The wrong account: lifted at once.');

    // Three reports of one ad count once; a conversation is another thing; an old one is past its time.
    upheldReport($seller, 'ad', $first->id);
    upheldReport($seller, 'ad', $first->id);
    upheldReport($seller, 'ad', $first->id);
    upheldReport($seller, 'conversation', 77);
    upheldReport($seller, 'ad', $second->id, daysAgo: 200);

    DB::enableQueryLog();
    $risk = riskOf($seller);
    $writes = array_filter(DB::getQueryLog(), static fn (array $query): bool => preg_match('/^\s*(insert|update|delete)/i', $query['query']) === 1);

    expect($risk)->toBe([80, RiskBand::High, ['strikes' => 30, 'sanctions' => 20, 'warnings' => 5, 'reports_upheld' => 20, 'ads_held' => 5]])
        // Worked out when asked: nothing is written, so nothing is stored and nothing acts.
        ->and($writes)->toBe([]);

    // Each factor stops at its limit, from configuration.
    config(['risk.seller.factors.strikes.max' => 15, 'risk.seller.bands.high_from' => 70]);
    expect(riskOf($seller))->toBe([65, RiskBand::Medium, ['strikes' => 15, 'sanctions' => 20, 'warnings' => 5, 'reports_upheld' => 20, 'ads_held' => 5]]);
});

it('takes points off for a long clean record, a checked identity and a verified business, never below zero', function (): void {
    $old = User::factory()->create(['created_at' => now()->subDays(400)]);
    Listing::factory()->count(5)->create(['user_id' => $old->id, 'status' => ListingStatus::Sold, 'published_at' => now()->subDays(100), 'expires_at' => now()->subDays(40), 'sold_at' => now()->subDays(60)]);

    expect(riskOf($old))->toBe([0, RiskBand::Low, ['long_standing' => -10]]);

    // What Identity says about a member (K-5-01, K-5-10), stood in for here.
    $new = User::factory()->create();
    app()->instance(TrustFacts::class, new class implements TrustFacts
    {
        public function of(array $memberIds): array
        {
            return array_combine($memberIds, array_map(static fn (int $id): MemberFacts => new MemberFacts($id, true, null, null, verifiedBusiness: 'Silva Motors', identityChecked: true), $memberIds));
        }

        public function recordReplies(array $replies): void {}
    });
    app()->forgetInstance(SellerRisk::class);

    expect(riskOf($new))->toBe([0, RiskBand::Low, ['new_account' => 15, 'no_ad_live_yet' => 10, 'identity_checked' => -10, 'verified_business' => -15]]);
});

it('switches a factor off from configuration', function (): void {
    config(['risk.seller.factors.new_account.enabled' => false]);

    expect(riskOf(User::factory()->create()))->toBe([10, RiskBand::Low, ['no_ad_live_yet' => 10]]);
});
