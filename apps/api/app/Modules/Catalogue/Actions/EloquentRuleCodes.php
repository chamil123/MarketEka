<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Catalogue\Contracts\RuleDecision;
use App\Modules\Catalogue\Contracts\RuleSeverity;
use App\Modules\Catalogue\Models\RuleCode;

/**
 * Rules from the `rule_codes` table, kept in the catalogue cache as plain rows (the cache restores
 * only the classes config/cache.php lists).
 */
final class EloquentRuleCodes implements RuleCodes
{
    public function all(): array
    {
        return array_values(array_filter(array_map(self::toData(...), self::rows()), static fn (RuleCodeData $rule): bool => $rule->active));
    }

    public function find(string $code): ?RuleCodeData
    {
        foreach (self::rows() as $row) {
            if ($row['code'] === $code) {
                return self::toData($row);
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = CatalogueCache::remember('rule_codes', static fn (): array => RuleCode::query()->orderBy('position')->orderBy('code')->get()
            ->map(static fn (RuleCode $rule): array => [...$rule->attributesToArray(), 'applies_to' => $rule->applies_to])->values()->all());

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function toData(array $row): RuleCodeData
    {
        $texts = static fn (string $field): array => ['en' => (string) $row["{$field}_en"], 'si' => (string) $row["{$field}_si"], 'ta' => (string) $row["{$field}_ta"]];

        return new RuleCodeData(
            code: (string) $row['code'],
            group: (string) $row['group'],
            groupNames: $texts('group'),
            decision: RuleDecision::from((string) $row['decision']),
            severity: RuleSeverity::from((string) $row['severity']),
            titles: $texts('title'),
            explanations: $texts('explanation'),
            fixHints: ($row['fix_hint_en'] ?? null) === null ? null : $texts('fix_hint'),
            appliesTo: array_values(array_map('strval', (array) $row['applies_to'])),
            active: $row['status'] === 'active',
            appealable: (bool) ($row['appealable'] ?? true),
        );
    }
}
