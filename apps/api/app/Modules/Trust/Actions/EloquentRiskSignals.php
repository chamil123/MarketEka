<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Trust\Contracts\RiskRule;
use App\Modules\Trust\Contracts\RiskSignal;
use App\Modules\Trust\Contracts\RiskSignals;
use App\Modules\Trust\Models\RiskEvent;
use Carbon\CarbonImmutable;

final class EloquentRiskSignals implements RiskSignals
{
    public function of(int $listingId, ?CarbonImmutable $since = null): array
    {
        $signals = [];
        $events = RiskEvent::query()->where('subject_type', RiskEvent::LISTING)->where('subject_id', $listingId)
            ->when($since !== null, static fn ($query) => $query->where('created_at', '>=', $since))
            ->orderBy('id')->get();

        foreach ($events as $event) {
            $rule = RiskRule::tryFrom($event->rule);
            if ($rule !== null) {
                $signals[] = new RiskSignal($rule, $event->rule_code, $event->score, $event->context, $event->created_at);
            }
        }

        return $signals;
    }
}
