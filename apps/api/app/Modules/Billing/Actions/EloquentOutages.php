<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OutageData;
use App\Modules\Billing\Contracts\Outages;
use App\Modules\Billing\Models\Outage;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;

/** Outages staff record (K-6-08); what each gives back is the fair-delivery rule's. */
final readonly class EloquentOutages implements Outages
{
    public function __construct(private FairDelivery $fair) {}

    public function list(TableQuery $query): TableResult
    {
        $rows = Outage::query();
        $query->applySort($rows, ['starts_at' => 'starts_at']);

        return $query->paginate($rows, static fn (Outage $outage): OutageData => self::data($outage));
    }

    public function record(string $what, CarbonImmutable $from, CarbonImmutable $to, int $staffId, string $reason): OutageData
    {
        return self::data($this->fair->outage($what, $from, $to, $staffId, $reason));
    }

    private static function data(Outage $outage): OutageData
    {
        return new OutageData(
            publicId: $outage->public_id,
            what: $outage->what,
            startsAt: $outage->starts_at,
            endsAt: $outage->ends_at,
            reason: $outage->reason,
            recordedBy: $outage->recorded_by,
            boostsExtended: $outage->boosts_extended,
            bumpsRepeated: $outage->bumps_repeated,
            createdAt: $outage->created_at ?? $outage->starts_at,
        );
    }
}
