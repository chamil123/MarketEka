<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\SynonymEditor;
use App\Modules\Catalogue\Models\SearchSynonym;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\IndexLayout;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\SearchEngine;

/**
 * The synonym dictionary in search (K-3-04): each word of a group, in its romanised key, stands
 * for every other; the engine gets the dictionary with a rebuild and whenever staff change it.
 * Place aliases are indexed with each ad, so places need no group.
 */
function synonymEngine(): ArrayEngine
{
    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);

    return $engine;
}

function publicIdsFor(string $text): array
{
    return app(ListingSearch::class)->search(new SearchQuery($text))->publicIds;
}

it('gives the engine each word in its key with the others of its groups', function (): void {
    $synonyms = app(IndexLayout::class)->synonyms();
    assert(is_array($synonyms));

    // ගෙදර (gedara) and வீடு (vidu) mean house; the key joins "veedu" and "vidu" already.
    expect($synonyms['gedara'])->toContain('house', 'nivasa', 'vidu')
        ->and($synonyms['house'])->toContain('gedara')
        ->and($synonyms)->not->toHaveKey('veedu')
        // සුසුකි is "susuki" in the key, so it needs the group to meet "suzuki".
        ->and($synonyms['susuki'])->toContain('suzuki')
        // A group whose spellings share one key adds nothing: ටොයොටා is "toyota".
        ->and($synonyms)->not->toHaveKey('toyota');
});

it('finds an ad by a word that is in none of its text, through the dictionary', function (): void {
    $house = Listing::factory()->in('houses-sale')->create([
        'title' => 'Two storey house with garden', 'attribute_values' => [], 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
    ]);
    app(RebuildIndex::class)->run();

    expect(publicIdsFor('gedara'))->toBe([$house->public_id])
        ->and(publicIdsFor('ගෙදර'))->toBe([$house->public_id]);
});

it('finds an ad by the other names of its town', function (): void {
    $kandy = app(Places::class)->district('kandy');
    $ad = Listing::factory()->create([
        'title' => 'Toyota Axio 2017', 'district_id' => $kandy?->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
    ]);
    app(RebuildIndex::class)->run();

    expect($kandy?->aliases)->toContain('Senkadagala')
        ->and(publicIdsFor('senkadagala axio'))->toBe([$ad->public_id]);
});

it('gives the engine a changed dictionary at once, without a rebuild', function (): void {
    $bike = Listing::factory()->in('bicycles')->create([
        'title' => 'Mountain bicycle, 21 gears', 'attribute_values' => [], 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
    ]);
    app(RebuildIndex::class)->run();
    expect(publicIdsFor('pushbike'))->toBe([]);

    $group = SearchSynonym::query()->where('term', 'bicycle')->firstOrFail();
    app(SynonymEditor::class)->update($group->id, ['term' => 'bicycle', 'equivalents' => [...$group->equivalents, 'pushbike'], 'scope' => 'category', 'status' => 'active'], staffMember(StaffRole::ContentManager)->id);

    expect(publicIdsFor('pushbike'))->toBe([$bike->public_id])
        ->and(synonymEngine()->log)->toContain('configure test_listings_lk');
});
