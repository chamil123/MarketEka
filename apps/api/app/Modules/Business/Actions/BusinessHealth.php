<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\LeadStatus;
use App\Modules\Business\Models\BusinessLead;
use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;

/**
 * Business figures for the health dashboard (K-4-22): how many buyers wait longer than
 * `members.leads.unanswered_minutes` for a verified business to answer them (K-5-04). A count, never
 * a business or a member.
 */
final class BusinessHealth implements HealthFigures
{
    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [];
    }

    public function now(): array
    {
        return [
            'contacts.business_leads_waiting' => BusinessLead::query()
                ->join('businesses', 'businesses.id', '=', 'business_leads.business_id')
                ->where('businesses.verification_status', 'verified')->where('businesses.status', 'active')
                ->whereNotNull('business_leads.waiting_since')
                ->where('business_leads.waiting_since', '<=', now()->subMinutes(LeadInbox::unansweredMinutes()))
                ->where('business_leads.status', '!=', LeadStatus::Closed->value)
                ->count(),
        ];
    }
}
