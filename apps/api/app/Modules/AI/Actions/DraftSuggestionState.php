<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

use App\Shared\Features\Features;
use Illuminate\Support\Facades\Cache;

/**
 * Whether suggestions from photos run (D29), and the markers that make a burst of photos one run
 * and tell the website a run is coming.
 */
final readonly class DraftSuggestionState
{
    public function __construct(private Features $features) {}

    /** Both flags on and the photo reader configured. */
    public function on(): bool
    {
        return $this->features->enabled('ai') && $this->features->enabled('ai_suggestions') && VisionClient::configured();
    }

    /** True for the first photo of a burst: the run is queued then, and waits for the others. */
    public function claimRun(string $draftPublicId): bool
    {
        return Cache::add(self::lockKey($draftPublicId), 1, (int) config('ai.suggestions.delay_seconds', 15));
    }

    public function markPending(string $draftPublicId): void
    {
        Cache::put(self::pendingKey($draftPublicId), 1, (int) config('ai.suggestions.pending_seconds', 120));
    }

    public function pending(string $draftPublicId): bool
    {
        return Cache::has(self::pendingKey($draftPublicId));
    }

    public function finished(string $draftPublicId): void
    {
        Cache::forget(self::pendingKey($draftPublicId));
    }

    private static function lockKey(string $id): string
    {
        return "ai:suggest:{$id}";
    }

    private static function pendingKey(string $id): string
    {
        return "ai:suggest-pending:{$id}";
    }
}
