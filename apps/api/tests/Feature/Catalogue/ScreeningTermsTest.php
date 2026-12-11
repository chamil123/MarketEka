<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportScreeningTerms;
use App\Modules\Catalogue\Contracts\ScreeningTerms;
use App\Modules\Catalogue\Models\ScreeningTerm;

/**
 * The screening terms of the policy pack (K-0-14, K-2-17): loaded by `catalogue:import`, read by
 * the risk rules, retired (never deleted) when they leave the pack.
 */
function screeningPack(): array
{
    return json_decode((string) file_get_contents(config('catalogue.seed_path').'/policy/out/policy.json'), true);
}

it('loads every term of the policy pack, and loading again changes nothing', function (): void {
    $count = count(screeningPack()['screening_terms']);

    expect(ScreeningTerm::query()->count())->toBe($count)
        ->and(count(app(ScreeningTerms::class)->active()))->toBe($count);

    $again = (new ImportScreeningTerms)(config('catalogue.seed_path').'/policy/out/policy.json');
    expect($again->toArray())->toMatchArray(['created' => 0, 'updated' => 0, 'unchanged' => $count, 'retired' => 0]);

    $terms = array_map(static fn ($t): array => [$t->ruleCode, $t->lang, $t->term], app(ScreeningTerms::class)->active());
    expect($terms)->toContain(['P01', 'en', 'air rifle'], ['P01', 'latn', 'thuwakku'], ['P01', 'si', 'තුවක්කු'], ['F02', 'ta', 'முற்பணம்']);
});

it('retires a term that left the pack, so the rules stop using it', function (): void {
    $pack = screeningPack();
    $pack['screening_terms'] = array_values(array_filter($pack['screening_terms'], static fn (array $t): bool => $t['term'] !== 'air rifle'));
    $file = tempnam(sys_get_temp_dir(), 'policy');
    file_put_contents($file, json_encode($pack));

    expect((new ImportScreeningTerms)($file)->retired)->toBe(1);
    CatalogueCache::bump();

    $terms = array_map(static fn ($t): string => $t->term, app(ScreeningTerms::class)->active());
    expect($terms)->not->toContain('air rifle')
        ->and(ScreeningTerm::query()->where('term', 'air rifle')->value('status'))->toBe('retired');
});
