<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Support\Facades\DB;

/**
 * Members' requests about their data (K-4-18, K-4-19; 12 §3), and failed queue jobs.
 *
 * - closed_accounts: erased this long after they were closed (the date is set at closing).
 * - data_copies: a copy's file, deleted when its time is up (set when it is ready).
 * - data_requests: a request's row, 3 years after it was done, once its file is gone.
 * - failed_jobs: queue jobs that failed, which can carry a member's data, 30 days.
 */
final readonly class PrivacyRetention implements RetentionTask
{
    public function __construct(private DataRequests $requests) {}

    public function rules(): array
    {
        return [
            'closed_accounts' => fn (): int => $this->requests->eraseDue(),
            'data_copies' => fn (): int => $this->requests->forgetExpiredFiles(),
            'data_requests' => static fn (): int => Retention::delete(DataRequest::query()->where('status', DataRequestStatus::Done->value)
                ->whereNull('file_key')->where('completed_at', '<', Retention::before('data_requests'))),
            'failed_jobs' => static fn (): int => Retention::delete(DB::table('failed_jobs')->where('failed_at', '<', Retention::before('failed_jobs'))),
        ];
    }
}
