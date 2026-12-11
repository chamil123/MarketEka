<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Prepares a member's copy of their data in the queue (K-4-18). */
final class PrepareDataExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly int $requestId) {}

    public function handle(DataRequests $requests): void
    {
        $request = DataRequest::query()->find($this->requestId);
        if ($request !== null) {
            $requests->prepare($request);
        }
    }
}
