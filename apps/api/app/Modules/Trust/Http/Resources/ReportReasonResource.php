<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Resources;

use App\Modules\Trust\Contracts\ReportReason;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One reason a member may give for a report (K-4-07), in the request's language, worded for what
 * they report (the request's `target`).
 *
 * @mixin ReportReason
 */
final class ReportReasonResource extends JsonResource
{
    /**
     * @return array{key: string, label: string, needs_details: bool}
     */
    public function toArray(Request $request): array
    {
        /** @var ReportReason $reason */
        $reason = $this->resource;

        return [
            'key' => $reason->value,
            'label' => $reason->label(Locale::current(), ReportTarget::tryFrom((string) $request->query('target')) ?? ReportTarget::Conversation),
            // The member must say what happened in their own words.
            'needs_details' => $reason->needsDetails(),
        ];
    }
}
