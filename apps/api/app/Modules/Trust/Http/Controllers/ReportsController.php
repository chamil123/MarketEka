<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Controllers;

use App\Modules\Trust\Actions\Reports;
use App\Modules\Trust\Contracts\ReportReason;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Modules\Trust\Http\Resources\ReportReasonResource;
use App\Modules\Trust\Http\Resources\ReportResource;
use App\Shared\Http\ApiException;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Members' reports (TRS-01, FR-T1): on a conversation (K-4-07) or an ad (K-4-08). A moderator
 * reads what was reported and decides under the published rules; the reporter is told it came,
 * and whether action was taken (K-4-08).
 */
final class ReportsController
{
    public function __construct(private readonly Reports $reports) {}

    /**
     * The reasons a member chooses from when they report something, in the request's language,
     * in the order to show them. `needs_details`: the member must say what happened.
     *
     * @unauthenticated
     */
    public function reasons(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            // What is reported: conversation or ad.
            'target' => ['required', Rule::enum(ReportTarget::class)],
        ]);

        return ReportReasonResource::collection(ReportReason::for(ReportTarget::from((string) $data['target'])));
    }

    /**
     * Reports something the member came across: the other side's conduct in one of their
     * conversations (or one message of it, `message`), or another member's ad (on the site, paused
     * or ended). 201 with the report;
     * 200 with the member's report on it that is still open, when they report it again (it does
     * not count again).
     *
     * @throws ApiException not_found (not a conversation of the member's, or no such ad), report_own (409: their own ad)
     * @throws ValidationException reason, details
     * @throws TooManyAttempts reports
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // What is reported: conversation or ad.
            'target' => ['required', Rule::enum(ReportTarget::class)],
            // Its public id.
            'id' => ['required', 'string', 'size:26'],
            // One of the reasons for it (GET /reports/reasons).
            'reason' => ['required', Rule::enum(ReportReason::class)],
            // What happened, in the member's own words: required when the reason needs details.
            'details' => ['nullable', 'string', 'max:8000'],
            // A conversation only: the one message reported, which the other person wrote (its id).
            'message' => ['nullable', 'string', 'size:26', 'prohibited_unless:target,conversation'],
        ]);
        $target = ReportTarget::from((string) $data['target']);
        $reason = ReportReason::from((string) $data['reason']);
        if (! in_array($reason, ReportReason::for($target), true)) {
            throw ValidationException::withMessages(['reason' => __('validation.in', ['attribute' => 'reason'])]);
        }

        $report = $this->reports->file((int) $request->user()?->getAuthIdentifier(), $target, (string) $data['id'], $reason, isset($data['details']) ? (string) $data['details'] : null, $request, isset($data['message']) ? (string) $data['message'] : null);
        $resource = new ReportResource($report);
        if (! $report->wasRecentlyCreated) {
            return $resource->response();
        }

        return $resource->response()->setStatusCode(201);
    }
}
