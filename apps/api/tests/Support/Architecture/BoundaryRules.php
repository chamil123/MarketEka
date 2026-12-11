<?php

declare(strict_types=1);

namespace Tests\Support\Architecture;

use App\Shared\Modules\ModuleRegistry;

/**
 * The module rules of 10-technical-architecture.md §5.2, checked against source code.
 * Each method returns human-readable violations; an empty list means the rule holds.
 */
final class BoundaryRules
{
    /**
     * Rule: a module references another module only if config/modules.php allows the edge,
     * and only that module's public Contracts\ and Events\ classes. The shared kernel
     * references no module.
     *
     * @param  array<string, array{depends_on: list<string>}>  $modules
     * @param  array<string, string>  $files  path => PHP source
     * @return list<string>
     */
    public static function referenceViolations(array $modules, array $files): array
    {
        $violations = [];

        foreach ($files as $path => $code) {
            $scan = DependencyScanner::scan($code);
            $owner = ModuleRegistry::moduleOf($scan['namespace'].'\\X');
            $isShared = $scan['namespace'] === 'App\\Shared' || str_starts_with($scan['namespace'], 'App\\Shared\\');

            foreach ($scan['references'] as $reference) {
                $target = ModuleRegistry::moduleOf($reference['name']);

                if ($target === null || $target === $owner) {
                    continue;
                }

                $where = "{$path}:{$reference['line']}";

                if ($isShared) {
                    $violations[] = "{$where}: the shared kernel must not depend on a module ({$reference['name']})";

                    continue;
                }

                if ($owner === null) {
                    continue; // framework glue outside app/Modules and app/Shared
                }

                if (! isset($modules[$target])) {
                    $violations[] = "{$where}: {$owner} refers to {$target}, which is not a module in config/modules.php";

                    continue;
                }

                if (! in_array($target, $modules[$owner]['depends_on'] ?? [], true)) {
                    $violations[] = "{$where}: {$owner} may not depend on {$target} (add it to depends_on in config/modules.php "
                        ."only if the architecture allows it) — {$reference['name']}";

                    continue;
                }

                if (! ModuleRegistry::isPublic($reference['name'])) {
                    $violations[] = "{$where}: {$owner} uses {$target}'s internal class {$reference['name']}; "
                        .'only '.implode('\\ and ', ModuleRegistry::PUBLIC_NAMESPACES).'\\ are public';
                }
            }
        }

        return $violations;
    }

    /**
     * Rule: the declared dependencies form a graph without cycles, between modules that exist.
     *
     * @param  array<string, array{depends_on: list<string>}>  $modules
     * @return list<string>
     */
    public static function graphViolations(array $modules): array
    {
        $violations = [];

        foreach ($modules as $module => $definition) {
            foreach ($definition['depends_on'] as $target) {
                if ($target === $module) {
                    $violations[] = "{$module} depends on itself";
                } elseif (! isset($modules[$target])) {
                    $violations[] = "{$module} depends on unknown module {$target}";
                }
            }
        }

        $state = [];
        $visit = static function (string $module, array $path) use (&$visit, &$state, &$violations, $modules): void {
            if (($state[$module] ?? null) === 'done') {
                return;
            }
            if (($state[$module] ?? null) === 'open') {
                $violations[] = 'dependency cycle: '.implode(' -> ', [...$path, $module]);

                return;
            }
            $state[$module] = 'open';
            foreach ($modules[$module]['depends_on'] ?? [] as $target) {
                if (isset($modules[$target])) {
                    $visit($target, [...$path, $module]);
                }
            }
            $state[$module] = 'done';
        };

        foreach (array_keys($modules) as $module) {
            $visit($module, []);
        }

        return array_values(array_unique($violations));
    }

    /**
     * Rule: a migration creates only tables its owner owns, and every table has exactly one owner.
     *
     * @param  array<string, array{tables: list<string>}>  $modules
     * @param  list<string>  $sharedTables
     * @param  array<string, array<string, string>>  $migrations  owner (module name or "Shared") => [path => source]
     * @return list<string>
     */
    public static function tableViolations(array $modules, array $sharedTables, array $migrations): array
    {
        $violations = [];
        $owners = [];

        foreach ($modules as $module => $definition) {
            foreach ($definition['tables'] as $table) {
                $owners[$table][] = $module;
            }
        }
        foreach ($sharedTables as $table) {
            $owners[$table][] = 'Shared';
        }
        foreach ($owners as $table => $list) {
            if (count($list) > 1) {
                $violations[] = "table {$table} is owned by more than one of: ".implode(', ', $list);
            }
        }

        foreach ($migrations as $owner => $files) {
            foreach ($files as $path => $code) {
                preg_match_all('/Schema::create\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/', $code, $matches);
                foreach ($matches[1] as $table) {
                    $tableOwner = $owners[$table][0] ?? null;
                    if ($tableOwner === null) {
                        $violations[] = "{$path}: creates table {$table}, which no module owns (add it to config/modules.php or config/shared.php)";
                    } elseif ($tableOwner !== $owner) {
                        $violations[] = "{$path}: {$owner} creates table {$table}, which belongs to {$tableOwner}";
                    }
                }
            }
        }

        return $violations;
    }
}
