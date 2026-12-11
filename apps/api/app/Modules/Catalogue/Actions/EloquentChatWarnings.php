<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\ChatWarningAudience;
use App\Modules\Catalogue\Contracts\ChatWarningData;
use App\Modules\Catalogue\Contracts\ChatWarningDetect;
use App\Modules\Catalogue\Contracts\ChatWarnings;
use App\Modules\Catalogue\Models\ChatWarning;

/**
 * Warnings from the `chat_warnings` table, kept in the catalogue cache as plain rows (the cache
 * restores only the classes config/cache.php lists).
 */
final class EloquentChatWarnings implements ChatWarnings
{
    public function active(): array
    {
        /** @var list<array{key: string, shown_to: string, detect: string, text_en: string, text_si: string, text_ta: string, terms: list<array{lang: string, term: string}>}> $rows */
        $rows = CatalogueCache::remember('chat_warnings', static fn (): array => ChatWarning::query()
            ->where('status', 'active')->orderBy('position')->orderBy('key')->get()
            ->map(static fn (ChatWarning $w): array => [
                'key' => $w->key, 'shown_to' => $w->shown_to, 'detect' => $w->detect,
                'text_en' => $w->text_en, 'text_si' => $w->text_si, 'text_ta' => $w->text_ta, 'terms' => $w->terms,
            ])->values()->all());

        return array_map(static fn (array $row): ChatWarningData => new ChatWarningData(
            key: $row['key'],
            shownTo: ChatWarningAudience::from($row['shown_to']),
            detect: ChatWarningDetect::from($row['detect']),
            texts: ['en' => $row['text_en'], 'si' => $row['text_si'], 'ta' => $row['text_ta']],
            terms: $row['terms'],
        ), $rows);
    }
}
