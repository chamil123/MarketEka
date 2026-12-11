<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\ScreeningTermData;
use App\Modules\Catalogue\Contracts\ScreeningTerms;
use App\Modules\Catalogue\Models\ScreeningTerm;

/**
 * Terms from the `screening_terms` table, kept in the catalogue cache as plain rows (the cache
 * restores only the classes config/cache.php lists).
 */
final class EloquentScreeningTerms implements ScreeningTerms
{
    public function active(): array
    {
        /** @var list<array{rule_code: string, lang: string, term: string}> $rows */
        $rows = CatalogueCache::remember('screening_terms', static fn (): array => ScreeningTerm::query()
            ->where('status', 'active')->orderBy('rule_code')->orderBy('lang')->orderBy('term')
            ->get(['rule_code', 'lang', 'term'])
            ->map(static fn (ScreeningTerm $t): array => ['rule_code' => $t->rule_code, 'lang' => $t->lang, 'term' => $t->term])
            ->values()->all());

        return array_map(static fn (array $row): ScreeningTermData => new ScreeningTermData($row['rule_code'], $row['lang'], $row['term']), $rows);
    }
}
