<?php

declare(strict_types=1);

use App\Shared\Modules\ModuleRegistry;
use Tests\Support\Architecture\BoundaryRules;

/**
 * Module rules from docs/marketplace-research/10-technical-architecture.md §5.2.
 * The build fails if a module reaches into another module's internals.
 */

/**
 * @return array<string, string> path relative to the app root => source
 */
function phpSources(string $directory): array
{
    $files = [];
    if (! is_dir($directory)) {
        return $files;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }
    }
    ksort($files);

    return $files;
}

it('keeps every module inside its declared dependencies and public contracts', function (): void {
    $violations = BoundaryRules::referenceViolations(
        ModuleRegistry::all(),
        phpSources(base_path('app/Modules')) + phpSources(base_path('app/Shared')),
    );

    expect($violations)->toBe([], implode(PHP_EOL, $violations));
});

it('declares a dependency graph without cycles', function (): void {
    $violations = BoundaryRules::graphViolations(ModuleRegistry::all());

    expect($violations)->toBe([], implode(PHP_EOL, $violations));
});

it('creates each table only in the migrations of its owner', function (): void {
    $migrations = ['Shared' => phpSources(database_path('migrations'))];
    foreach (ModuleRegistry::names() as $module) {
        $migrations[$module] = phpSources(app_path("Modules/{$module}/Database/Migrations"));
    }
    $shared = array_merge(config('shared.tables.shared'), config('shared.tables.framework'));

    $violations = BoundaryRules::tableViolations(ModuleRegistry::all(), $shared, $migrations);

    expect($violations)->toBe([], implode(PHP_EOL, $violations));
});

it('has a folder and a service provider for every module, and nothing else in app/Modules', function (): void {
    $folders = array_map('basename', glob(app_path('Modules/*'), GLOB_ONLYDIR) ?: []);
    sort($folders);
    $declared = ModuleRegistry::names();
    sort($declared);

    expect($folders)->toBe($declared);

    foreach ($declared as $module) {
        expect(class_exists(ModuleRegistry::providerFor($module)))->toBeTrue("{$module} has no {$module}ServiceProvider")
            ->and(app()->getProviders(ModuleRegistry::providerFor($module)))->not->toBeEmpty("{$module}ServiceProvider is not registered");
    }
});

it('tells static analysis about every module that has migrations', function (): void {
    $neon = (string) file_get_contents(base_path('phpstan.neon'));

    foreach (glob(app_path('Modules/*/Database/Migrations'), GLOB_ONLYDIR) ?: [] as $directory) {
        $relative = str_replace('\\', '/', substr($directory, strlen(base_path()) + 1));
        expect(str_contains($neon, $relative))->toBeTrue("add {$relative} to databaseMigrationsPath in phpstan.neon");
    }
});

it('lets nothing depend on the back office', function (): void {
    foreach (ModuleRegistry::all() as $module => $definition) {
        expect(in_array('BackOffice', $definition['depends_on'], true))->toBeFalse("{$module} depends on BackOffice");
    }
});

arch('modules and the shared kernel declare strict types')
    ->expect(['App\Modules', 'App\Shared'])
    ->toUseStrictTypes();

arch('no debugging calls are left in the code')
    ->preset()->php();

arch('no insecure functions are used')
    ->preset()->security();
