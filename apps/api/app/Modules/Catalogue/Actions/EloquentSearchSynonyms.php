<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\SearchSynonyms;
use App\Modules\Catalogue\Contracts\SynonymGroup;
use App\Modules\Catalogue\Contracts\SynonymScope;
use App\Modules\Catalogue\Models\SearchSynonym;

/**
 * Groups from the `search_synonyms` table, kept in the catalogue cache as plain rows (the cache
 * restores only the classes config/cache.php lists).
 */
final class EloquentSearchSynonyms implements SearchSynonyms
{
    public function __construct(private readonly Markets $markets) {}

    public function active(): array
    {
        $market = $this->markets->default();
        /** @var list<array{term: string, equivalents: list<string>, scope: string}> $rows */
        $rows = CatalogueCache::remember("search_synonyms:{$market->code}", static fn (): array => SearchSynonym::query()
            ->where('market_id', $market->id)->where('status', 'active')->orderBy('scope')->orderBy('term')
            ->get(['term', 'equivalents', 'scope'])
            ->map(static fn (SearchSynonym $s): array => ['term' => $s->term, 'equivalents' => $s->equivalents, 'scope' => $s->scope])
            ->values()->all());

        return array_map(static fn (array $row): SynonymGroup => new SynonymGroup($row['term'], $row['equivalents'], SynonymScope::from($row['scope'])), $rows);
    }
}
