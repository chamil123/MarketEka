<?php

declare(strict_types=1);

use Tests\Support\Architecture\BoundaryRules;
use Tests\Support\Architecture\DependencyScanner;

/**
 * Tests of the boundary checker itself: each rule must catch a planted violation,
 * otherwise ModuleBoundariesTest would pass for the wrong reason.
 */
$modules = [
    'Identity' => ['depends_on' => [], 'tables' => ['users']],
    'Listings' => ['depends_on' => ['Identity'], 'tables' => ['listings']],
    'Trust' => ['depends_on' => ['Listings'], 'tables' => ['reports']],
];

it('finds imports, group imports, aliases and qualified names', function (): void {
    $code = <<<'PHP'
        <?php
        namespace App\Modules\Listings\Actions;

        use App\Modules\Identity\Contracts\{UserDirectory, UserSummary as Summary};
        use App\Modules\Identity\Events;
        use function App\Modules\Identity\Contracts\helper;

        final class PublishListing
        {
            use \App\Modules\Identity\Contracts\SomeTrait;

            public function __invoke(Summary $summary): void
            {
                $event = new Events\UserCreated();
                $fq = \App\Modules\Identity\Models\User::class;
                $text = 'App\Modules\Identity\Models\Ignored';
                $fn = function () use ($summary) {};
            }
        }
        PHP;

    $names = array_column(DependencyScanner::scan($code)['references'], 'name');

    expect(DependencyScanner::scan($code)['namespace'])->toBe('App\Modules\Listings\Actions')
        ->and($names)->toContain(
            'App\Modules\Identity\Contracts\UserDirectory',
            'App\Modules\Identity\Contracts\UserSummary',
            'App\Modules\Identity\Events',
            'App\Modules\Identity\Contracts\helper',
            'App\Modules\Identity\Contracts\SomeTrait',
            'App\Modules\Identity\Events\UserCreated',
            'App\Modules\Identity\Models\User',
        )
        ->and($names)->not->toContain('App\Modules\Identity\Models\Ignored');
});

it('allows a declared dependency on another module\'s contracts and events', function () use ($modules): void {
    $code = '<?php namespace App\Modules\Listings\Actions; use App\Modules\Identity\Contracts\UserDirectory; use App\Modules\Identity\Events\UserCreated;';

    expect(BoundaryRules::referenceViolations($modules, ['a.php' => $code]))->toBe([]);
});

it('rejects a reference to another module\'s internals', function () use ($modules): void {
    $code = '<?php namespace App\Modules\Listings\Actions; use App\Modules\Identity\Models\User;';

    expect(BoundaryRules::referenceViolations($modules, ['a.php' => $code]))
        ->toHaveCount(1)
        ->sequence(fn ($v) => $v->toContain("internal class App\Modules\Identity\Models\User"));
});

it('rejects an undeclared dependency, even on contracts', function () use ($modules): void {
    $code = '<?php namespace App\Modules\Identity\Actions; use App\Modules\Listings\Contracts\ListingReader;';

    expect(BoundaryRules::referenceViolations($modules, ['a.php' => $code]))
        ->toHaveCount(1)
        ->sequence(fn ($v) => $v->toContain('Identity may not depend on Listings'));
});

it('rejects the shared kernel depending on a module', function () use ($modules): void {
    $code = '<?php namespace App\Shared\Money; use App\Modules\Listings\Contracts\ListingReader;';

    expect(BoundaryRules::referenceViolations($modules, ['a.php' => $code]))
        ->toHaveCount(1)
        ->sequence(fn ($v) => $v->toContain('shared kernel must not depend on a module'));
});

it('rejects a dependency cycle', function (): void {
    $cyclic = [
        'A' => ['depends_on' => ['B']],
        'B' => ['depends_on' => ['C']],
        'C' => ['depends_on' => ['A']],
    ];

    expect(BoundaryRules::graphViolations($cyclic))
        ->toHaveCount(1)
        ->sequence(fn ($v) => $v->toBe('dependency cycle: A -> B -> C -> A'));
});

it('rejects a migration that creates another module\'s table or an unowned table', function () use ($modules): void {
    $migrations = ['Listings' => [
        'm1.php' => "<?php Schema::create('users', function () {});",
        'm2.php' => "<?php Schema::create('mystery', function () {});",
        'm3.php' => "<?php Schema::create('listings', function () {});",
    ]];

    $violations = BoundaryRules::tableViolations($modules, [], $migrations);

    expect($violations)->toHaveCount(2)
        ->and($violations[0])->toContain('Listings creates table users, which belongs to Identity')
        ->and($violations[1])->toContain('creates table mystery, which no module owns');
});
