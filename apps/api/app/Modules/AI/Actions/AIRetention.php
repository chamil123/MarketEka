<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

use App\Modules\AI\Models\AiResult;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;

/**
 * AI runs are kept 12 months (11 §12), long enough to judge a feature over a season.
 */
final class AIRetention implements RetentionTask
{
    public function rules(): array
    {
        return [
            'ai_results' => static fn (): int => Retention::delete(AiResult::query()->where('created_at', '<', Retention::before('ai_results'))),
        ];
    }
}
