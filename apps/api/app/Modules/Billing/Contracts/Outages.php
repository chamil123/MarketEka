<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Outages of the site or its search (K-6-08), for staff: recording one gives the boosts that ran
 * through it their time again, and repeats the bumps done in it (the fair-delivery rule).
 */
interface Outages
{
    /** @return TableResult<OutageData> the newest first */
    public function list(TableQuery $query): TableResult;

    /**
     * Records an outage, with a reason (audited), and gives its time back.
     *
     * @param  'site'|'search'|string  $what
     *
     * @throws ValidationException what, starts_at, ends_at, reason
     */
    public function record(string $what, CarbonImmutable $from, CarbonImmutable $to, int $staffId, string $reason): OutageData;
}
