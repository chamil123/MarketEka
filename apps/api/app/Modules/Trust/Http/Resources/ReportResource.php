<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Resources;

use App\Modules\Trust\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A report as its reporter sees it (K-4-07): its reference, what they gave as the reason, and
 * where it is. Never who handled it, or anything about the member reported.
 *
 * @mixin Report
 */
final class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Report $report */
        $report = $this->resource;

        return [
            // The report's reference.
            'id' => (string) $report->public_id,
            /** @var 'conversation' */
            'target' => (string) $report->target_type,
            // The reason given (GET /reports/reasons).
            'reason' => (string) $report->reason,
            /** @var 'open'|'actioned'|'dismissed' open: waiting for a moderator. */
            'status' => (string) $report->status,
            'created_at' => $report->created_at->toIso8601ZuluString(),
        ];
    }
}
