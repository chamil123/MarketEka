<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Trust\Contracts\RiskBand;
use App\Modules\Trust\Contracts\RiskRule;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Contracts\SanctionType;
use App\Modules\Trust\Contracts\SellerRisk;
use App\Modules\Trust\Contracts\SellerRiskFactor;
use App\Modules\Trust\Contracts\SellerRiskLine;
use App\Modules\Trust\Contracts\SellerRiskScore;
use App\Modules\Trust\Models\Report;
use App\Modules\Trust\Models\RiskEvent;
use App\Modules\Trust\Models\Sanction;
use Carbon\CarbonImmutable;

/**
 * The seller risk score as a points system (K-7-10, TRS-09; 05: "start as a transparent points
 * system from rules; a trained model needs months of labelled outcomes we do not have"). Every
 * number is configuration (config/risk.php `seller`) [A], to adjust from what moderators find.
 *
 * Each factor reads what Marketeka already records for another purpose; nothing new is collected
 * about a member, and the score itself is not stored.
 */
final class RuleBasedSellerRisk implements SellerRisk
{
    /** The member's ads looked at for "ads the risk rules held". */
    private const int RECENT_ADS = 200;

    /** Upheld reports read, the newest first. */
    private const int RECENT_REPORTS = 200;

    public function __construct(
        private readonly Members $members,
        private readonly TrustFacts $facts,
        private readonly ListingRisk $ads,
        private readonly Sanctions $sanctions,
    ) {}

    public function of(int $memberId): SellerRiskScore
    {
        $member = $this->members->find($memberId);
        if ($member === null) {
            return new SellerRiskScore(0, RiskBand::Low, []);
        }
        $now = now()->toImmutable();
        $age = $member->memberSince === null ? null : max(0, (int) $member->memberSince->diffInDays($now));
        $strikes = $this->sanctions->strikes($memberId)->count();
        $published = $this->ads->publishedCount($memberId);
        $facts = $this->facts->of([$memberId])[$memberId] ?? null;

        $lines = array_values(array_filter([
            $this->newAccount($age),
            $published === 0 ? self::flat(SellerRiskFactor::NoAdLiveYet) : null,
            self::counted(SellerRiskFactor::Strikes, $strikes),
            self::counted(SellerRiskFactor::Sanctions, fn (CarbonImmutable $since): int => self::sanctionsSince($memberId, $since, [SanctionType::PostingBlock, SanctionType::Suspension, SanctionType::Ban]), $now),
            self::counted(SellerRiskFactor::Warnings, fn (CarbonImmutable $since): int => self::sanctionsSince($memberId, $since, [SanctionType::Warning]), $now),
            self::counted(SellerRiskFactor::ReportsUpheld, fn (CarbonImmutable $since): int => self::reportsUpheldSince($memberId, $since), $now),
            self::counted(SellerRiskFactor::AdsHeld, fn (CarbonImmutable $since): int => $this->adsHeldSince($memberId, $since), $now),
            $facts?->identityChecked === true ? self::flat(SellerRiskFactor::IdentityChecked) : null,
            $facts?->verifiedBusiness !== null ? self::flat(SellerRiskFactor::VerifiedBusiness) : null,
            $this->longStanding($age, $published, $strikes),
        ]));

        $score = max(0, min(100, array_sum(array_map(static fn (SellerRiskLine $line): int => $line->points, $lines))));

        return new SellerRiskScore($score, self::band($score), $lines);
    }

    private function newAccount(?int $age): ?SellerRiskLine
    {
        $rule = self::rule(SellerRiskFactor::NewAccount);
        $days = (int) ($rule['days'] ?? 30);

        return $rule === null || $age === null || $age >= $days ? null : new SellerRiskLine(SellerRiskFactor::NewAccount, (int) ($rule['points'] ?? 0), $age, $days);
    }

    private function longStanding(?int $age, int $published, int $strikes): ?SellerRiskLine
    {
        $rule = self::rule(SellerRiskFactor::LongStanding);
        $days = (int) ($rule['days'] ?? 365);
        if ($rule === null || $age === null || $age < $days || $published < (int) ($rule['ads'] ?? 5) || $strikes > 0) {
            return null;
        }

        return new SellerRiskLine(SellerRiskFactor::LongStanding, (int) ($rule['points'] ?? 0), $published, $days);
    }

    /** A factor that is simply true: its points, once. */
    private static function flat(SellerRiskFactor $factor): ?SellerRiskLine
    {
        $rule = self::rule($factor);

        return $rule === null ? null : new SellerRiskLine($factor, (int) ($rule['points'] ?? 0));
    }

    /**
     * A factor counted per thing: its points for each, up to its `max`. With a period (`days`),
     * the count is asked for since then.
     *
     * @param  int|(callable(CarbonImmutable): int)  $count
     */
    private static function counted(SellerRiskFactor $factor, int|callable $count, ?CarbonImmutable $now = null): ?SellerRiskLine
    {
        $rule = self::rule($factor);
        if ($rule === null) {
            return null;
        }
        $days = is_int($count) ? null : max(1, (int) ($rule['days'] ?? 180));
        $found = is_int($count) ? $count : $count(($now ?? now()->toImmutable())->subDays((int) $days));
        if ($found <= 0) {
            return null;
        }
        $points = (int) ($rule['points'] ?? 0) * $found;
        $max = (int) ($rule['max'] ?? $points);

        return new SellerRiskLine($factor, $points >= 0 ? min($points, $max) : max($points, $max), $found, $days);
    }

    /**
     * Sanctions of these kinds imposed since then. One a staff member lifted does not count:
     * lifting is how a wrong one is undone. One that ended on its date does.
     *
     * @param  list<SanctionType>  $types
     */
    private static function sanctionsSince(int $memberId, CarbonImmutable $since, array $types): int
    {
        return Sanction::query()->where('user_id', $memberId)
            ->whereIn('type', array_map(static fn (SanctionType $type): string => $type->value, $types))
            ->where('starts_at', '>=', $since)
            ->whereNull('lifted_by')
            ->count();
    }

    /** Things reported about the member that staff acted on: ten reports of one ad count once. */
    private static function reportsUpheldSince(int $memberId, CarbonImmutable $since): int
    {
        return Report::query()->where('subject_id', $memberId)->where('status', EloquentReportDesk::ACTIONED)
            ->where('handled_at', '>=', $since)->orderByDesc('id')->limit(self::RECENT_REPORTS)
            ->get(['target_type', 'target_id'])
            ->unique(static fn (Report $report): string => "{$report->target_type}:{$report->target_id}")
            ->count();
    }

    /** The member's ads sent for review since then on which a risk rule fired, "new seller" aside (it is counted as the account's age). */
    private function adsHeldSince(int $memberId, CarbonImmutable $since): int
    {
        $ads = $this->ads->sentSince($memberId, $since, self::RECENT_ADS);

        return $ads === [] ? 0 : RiskEvent::query()->where('subject_type', RiskEvent::LISTING)->whereIn('subject_id', $ads)
            ->where('rule', '!=', RiskRule::NewSeller->value)->where('created_at', '>=', $since)
            ->distinct()->count('subject_id');
    }

    private static function band(int $score): RiskBand
    {
        return match (true) {
            $score >= (int) config('risk.seller.bands.high_from', 60) => RiskBand::High,
            $score >= (int) config('risk.seller.bands.medium_from', 30) => RiskBand::Medium,
            default => RiskBand::Low,
        };
    }

    /**
     * A factor's settings, or null when it is switched off.
     *
     * @return array<string, mixed>|null
     */
    private static function rule(SellerRiskFactor $factor): ?array
    {
        $rule = (array) config("risk.seller.factors.{$factor->value}", []);

        return ($rule['enabled'] ?? false) ? $rule : null;
    }
}
