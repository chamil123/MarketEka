<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\MemberStanding;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Listings\Contracts\SellerAds;
use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Contracts\Outcome;
use App\Modules\Trust\Contracts\SanctionData;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Contracts\SanctionType;
use App\Modules\Trust\Contracts\Strikes;
use App\Modules\Trust\Events\SanctionChanged;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Sanction;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sanctions, strikes, and what they do to an account. After every change the account is brought
 * in line with the sanctions in force (apply()): banned if a ban is, suspended if a suspension
 * is, else active; its ads held off the site while it is not active; new ads blocked until the
 * latest block ends. So lifting one of two suspensions leaves the account suspended.
 */
final class EloquentSanctions implements Sanctions
{
    private const int REASON_MIN = 10;

    /** Longest suspension with an end; longer is "until lifted" or a ban. */
    private const int MAX_DAYS = 365;

    public function __construct(
        private readonly RuleCodes $rules,
        private readonly Members $members,
        private readonly MemberStanding $standing,
        private readonly SellerAds $ads,
        private readonly AuditLog $audit,
    ) {}

    public function of(int $memberId): array
    {
        return Sanction::query()->where('user_id', $memberId)->orderByDesc('id')->get()
            ->map(static fn (Sanction $sanction): SanctionData => $sanction->toData())->values()->all();
    }

    public function find(int $sanctionId): ?SanctionData
    {
        return Sanction::query()->find($sanctionId)?->toData();
    }

    public function strikes(int $memberId): Strikes
    {
        $days = max(1, (int) config('moderation.strikes.days', 180));
        $severities = (array) config('moderation.strikes.severities', ['major', 'severe']);
        $decisions = ModerationDecision::query()->where('seller_id', $memberId)->whereNotNull('staff_id')->whereNotNull('rule_code')
            ->whereIn('decision', [Outcome::Return->value, Outcome::Remove->value])
            ->where('created_at', '>=', now()->subDays($days))->orderByDesc('id')->get();

        // An appeal that succeeded, or a second look that reversed it, removes the strike (data/policy APPEALS).
        $ids = $decisions->pluck('id')->all();
        $undone = [
            ...Appeal::query()->whereIn('decision_id', $ids)->where('status', AppealStatus::Overturned->value)->pluck('decision_id')->all(),
            ...DecisionCheck::query()->whereIn('decision_id', $ids)->where('status', CheckStatus::Reversed->value)->pluck('decision_id')->all(),
        ];

        $items = [];
        foreach ($decisions as $decision) {
            $severity = $this->rules->find((string) $decision->rule_code)?->severity->value;
            if (in_array($decision->id, $undone, true) || ! in_array($severity, $severities, true)) {
                continue;
            }
            $items[] = [
                'decision_id' => $decision->id,
                'listing_id' => $decision->listing_id,
                'rule_code' => (string) $decision->rule_code,
                'at' => $decision->created_at,
                'until' => $decision->created_at->addDays($days),
            ];
        }

        return new Strikes($items, count($items) >= max(1, (int) config('moderation.strikes.ban_review', 6)));
    }

    public function warn(int $memberId, int $staffId, string $ruleCode, string $reason): void
    {
        $this->impose($memberId, $staffId, SanctionType::Warning, $ruleCode, $reason, null, 'trust.sanction.warned');
    }

    public function suspend(int $memberId, int $staffId, string $ruleCode, string $reason, ?int $days): void
    {
        if ($days !== null && ($days < 1 || $days > self::MAX_DAYS)) {
            throw ValidationException::withMessages(['days' => __('trust::errors.sanction_days', ['max' => self::MAX_DAYS])]);
        }
        $this->impose($memberId, $staffId, SanctionType::Suspension, $ruleCode, $reason, $days === null ? null : now()->toImmutable()->addDays($days), 'trust.sanction.suspended');
    }

    public function ban(int $memberId, int $staffId, string $ruleCode, string $reason): void
    {
        $this->impose($memberId, $staffId, SanctionType::Ban, $ruleCode, $reason, null, 'trust.sanction.banned');
    }

    public function lift(int $sanctionId, int $staffId, string $reason): void
    {
        $reason = self::reason($reason);
        DB::transaction(function () use ($sanctionId, $staffId, $reason): void {
            $sanction = Sanction::query()->whereKey($sanctionId)->lockForUpdate()->first() ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if (! $sanction->toData()->active()) {
                throw new ApiException('sanction_not_active', 'trust::errors.sanction_not_active', 409);
            }
            $sanction->forceFill(['lifted_at' => now(), 'lifted_by' => $staffId, 'lift_reason' => $reason])->save();
            $this->apply($sanction->user_id);
            $this->audit->record('trust.sanction.lifted', 'user', $sanction->user_id, before: ['sanction_id' => $sanction->id, 'type' => $sanction->type->value], reason: $reason, actor: Actor::staff($staffId));
            self::announce($sanction, SanctionChanged::LIFTED);
        });
    }

    public function endExpired(): int
    {
        $ended = 0;
        // Suspensions, and blocks that hold the member's ads: both have ads to bring back.
        Sanction::query()
            ->where(static fn (Builder $type) => $type->where('type', SanctionType::Suspension->value)
                ->orWhere(static fn (Builder $block) => $block->where('type', SanctionType::PostingBlock->value)->where('pauses_ads', true)))
            ->whereNull('lifted_at')->whereNotNull('ends_at')->where('ends_at', '<=', now())
            ->orderBy('id')->each(function (Sanction $sanction) use (&$ended): void {
                DB::transaction(function () use ($sanction): void {
                    $sanction->forceFill(['lifted_at' => $sanction->ends_at])->save();
                    $this->apply($sanction->user_id);
                    $this->audit->record('trust.sanction.ended', 'user', $sanction->user_id, before: ['sanction_id' => $sanction->id, 'type' => $sanction->type->value], actor: Actor::system());
                    self::announce($sanction, SanctionChanged::ENDED);
                });
                $ended++;
            });

        return $ended;
    }

    /**
     * After a staff return or removal (K-2-19's decision log): a removal under a severe rule
     * suspends the account until the second look; a strike that reaches a threshold blocks new
     * ads for that many days.
     */
    public function afterDecision(ModerationDecision $decision): void
    {
        if ($decision->staff_id === null || $decision->rule_code === null || $decision->decision === Outcome::Approve) {
            return;
        }
        $severity = $this->rules->find($decision->rule_code)?->severity->value;

        if ($decision->decision === Outcome::Remove && in_array($severity, (array) config('moderation.second_review_severities', ['severe']), true)) {
            $this->automatic($decision, SanctionType::Suspension, null, 'trust.sanction.suspended');
        }

        $count = $this->strikes($decision->seller_id)->count();
        $blocks = (array) config('moderation.strikes.posting_blocks', []);
        if ($count > 0 && isset($blocks[$count])) {
            // From `pause_ads_at` strikes the block takes the member's ads off the site too (MODERATION.md §4).
            $pausesAds = $count >= max(1, (int) config('moderation.strikes.pause_ads_at', 5));
            $this->automatic($decision, SanctionType::PostingBlock, now()->toImmutable()->addDays(max(1, (int) $blocks[$count])), 'trust.sanction.posting_blocked', $pausesAds);
        }

        $this->apply($decision->seller_id);
    }

    /**
     * An appeal or a second look found a decision wrong: what it caused by itself (the suspension
     * after a severe removal, a block its strike tipped) is lifted.
     */
    public function undoDecision(int $decisionId, int $staffId, string $reason): void
    {
        $sanctions = Sanction::query()->where('decision_id', $decisionId)->whereNull('staff_id')->active()->get();
        foreach ($sanctions as $sanction) {
            $sanction->forceFill(['lifted_at' => now(), 'lifted_by' => $staffId, 'lift_reason' => Text::normalize($reason)])->save();
            $this->audit->record('trust.sanction.lifted', 'user', $sanction->user_id, before: ['sanction_id' => $sanction->id, 'type' => $sanction->type->value], reason: $reason, actor: Actor::staff($staffId));
            self::announce($sanction, SanctionChanged::LIFTED);
        }
        $memberId = ModerationDecision::query()->whereKey($decisionId)->value('seller_id');
        if (is_numeric($memberId)) {
            $this->apply((int) $memberId);
        }
    }

    /**
     * @throws ApiException not_found
     * @throws ValidationException rule_code, reason
     */
    private function impose(int $memberId, int $staffId, SanctionType $type, string $ruleCode, string $reason, ?CarbonImmutable $endsAt, string $action): void
    {
        if ($this->members->find($memberId) === null) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $ruleCode = strtoupper(trim($ruleCode));
        $rule = preg_match('/^[A-Z]\d{2}$/', $ruleCode) === 1 ? $this->rules->find($ruleCode) : null;
        $errors = [];
        if ($rule === null || ! $rule->active || ! $rule->removes()) {
            $errors['rule_code'] = __('trust::errors.sanction_rule');
        }
        $reason = Text::normalize($reason);
        if (Text::length($reason) < self::REASON_MIN) {
            $errors['reason'] = __('trust::errors.reason_required');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($memberId, $staffId, $type, $ruleCode, $reason, $endsAt, $action): void {
            $sanction = Sanction::query()->create([
                'user_id' => $memberId, 'type' => $type, 'rule_code' => $ruleCode, 'reason' => $reason, 'staff_id' => $staffId,
                'starts_at' => now(), 'ends_at' => $endsAt, 'created_at' => now(),
            ]);
            $this->apply($memberId);
            $this->audit->record($action, 'user', $memberId, after: ['sanction_id' => $sanction->id, 'rule_code' => $ruleCode, 'ends_at' => $endsAt?->toIso8601ZuluString()], reason: $reason, actor: Actor::staff($staffId));
            self::announce($sanction, SanctionChanged::IMPOSED);
        });
    }

    private function automatic(ModerationDecision $decision, SanctionType $type, ?CarbonImmutable $endsAt, string $action, bool $pausesAds = false): void
    {
        $sanction = Sanction::query()->create([
            'user_id' => $decision->seller_id, 'type' => $type, 'pauses_ads' => $pausesAds, 'rule_code' => $decision->rule_code, 'reason' => null, 'staff_id' => null,
            'decision_id' => $decision->id, 'starts_at' => now(), 'ends_at' => $endsAt, 'created_at' => now(),
        ]);
        $after = ['sanction_id' => $sanction->id, 'decision_id' => $decision->id, 'rule_code' => $decision->rule_code, 'ends_at' => $endsAt?->toIso8601ZuluString()];
        $this->audit->record($action, 'user', $decision->seller_id, after: $pausesAds ? [...$after, 'pauses_ads' => true] : $after, actor: Actor::system());
        self::announce($sanction, SanctionChanged::IMPOSED);
    }

    /** Tells the rest of the system, once the change is saved: Notifications tells the member (K-2-22). */
    private static function announce(Sanction $sanction, string $change): void
    {
        event(new SanctionChanged($sanction->user_id, $sanction->id, $sanction->type, $change, $sanction->rule_code, $sanction->ends_at, (bool) $sanction->pauses_ads));
    }

    /** Brings the account in line with the sanctions in force now. */
    private function apply(int $memberId): void
    {
        $member = $this->members->find($memberId);
        if ($member === null || $member->status === MemberStatus::Deleted) {
            return;
        }
        $active = Sanction::query()->where('user_id', $memberId)->active()->get();
        $status = match (true) {
            $active->contains('type', SanctionType::Ban) => MemberStatus::Banned,
            $active->contains('type', SanctionType::Suspension) => MemberStatus::Suspended,
            default => MemberStatus::Active,
        };
        $this->standing->setStatus($memberId, $status);
        // Off the site while the account is suspended or banned, or while a block from 5 strikes lasts.
        $paused = $active->contains(static fn (Sanction $s): bool => $s->type === SanctionType::PostingBlock && $s->pauses_ads);
        $this->ads->hold($memberId, $status !== MemberStatus::Active || $paused);

        $until = $active->where('type', SanctionType::PostingBlock)->max(static fn (Sanction $s): ?int => $s->ends_at?->getTimestamp());
        $this->standing->blockPosting($memberId, is_int($until) ? CarbonImmutable::createFromTimestamp($until) : null);
    }

    /** @throws ValidationException */
    private static function reason(string $reason): string
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < self::REASON_MIN) {
            throw ValidationException::withMessages(['reason' => __('trust::errors.reason_required')]);
        }

        return $reason;
    }
}
