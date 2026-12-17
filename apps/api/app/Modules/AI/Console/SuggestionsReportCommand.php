<?php

declare(strict_types=1);

namespace App\Modules\AI\Console;

use App\Modules\AI\Models\AiResult;
use Illuminate\Console\Command;

/**
 * How sellers used the suggestions from photos (D29): for each field, how often it was suggested,
 * and kept, changed or emptied once the seller saved the details. The figure that decides whether
 * a field keeps its photo sentence: if sellers change or empty more than a third of a field's
 * suggestions, drop it (AI-PHOTO-SUGGESTIONS.md §9).
 */
final class SuggestionsReportCommand extends Command
{
    protected $signature = 'ai:suggestions-report {--days=30 : How many days back}';

    protected $description = 'Per field: suggestions from photos, and how many sellers kept, changed or emptied';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        /** @var array<string, array{source: string, suggested: int, accepted: int, edited: int, rejected: int, unsaved: int}> $rows */
        $rows = [];
        $runs = 0;
        $empty = 0;

        AiResult::query()->where('task', AiResult::TASK_DRAFT)->where('created_at', '>=', now()->subDays($days))
            ->orderBy('id')->chunkById(500, function ($results) use (&$rows, &$runs, &$empty): void {
                foreach ($results as $result) {
                    /** @var AiResult $result */
                    $runs++;
                    $fields = $result->output['fields'] ?? [];
                    if ($fields === []) {
                        $empty++;
                    }
                    foreach ($fields as $key => $suggestion) {
                        $row = $rows[$key] ?? ['source' => $suggestion['source'], 'suggested' => 0, 'accepted' => 0, 'edited' => 0, 'rejected' => 0, 'unsaved' => 0];
                        $row['suggested']++;
                        match ($result->output['outcome'][$key] ?? null) {
                            'accepted' => $row['accepted']++,
                            'edited' => $row['edited']++,
                            'rejected' => $row['rejected']++,
                            default => $row['unsaved']++,
                        };
                        $rows[$key] = $row;
                    }
                }
            });

        $this->info("Last {$days} days: {$runs} drafts read, {$empty} with nothing to suggest.");
        if ($rows === []) {
            return self::SUCCESS;
        }
        ksort($rows);
        $table = [];
        foreach ($rows as $field => $row) {
            $saved = $row['accepted'] + $row['edited'] + $row['rejected'];
            $table[] = [$field, $row['source'], $row['suggested'], $row['accepted'], $row['edited'], $row['rejected'], $row['unsaved'],
                $saved === 0 ? '-' : round(100 * $row['accepted'] / $saved).'%'];
        }
        $this->table(['Field', 'Source', 'Suggested', 'Kept', 'Changed', 'Emptied', 'Not saved yet', 'Kept of saved'], $table);

        return self::SUCCESS;
    }
}
