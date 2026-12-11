<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing the wording of the published posting rules for the back office (K-4-21, ADM-05;
 * `content.manage`): each rule's title, why it exists, and how to fix an ad that breaks it, in
 * three languages. What a rule does (its code, group, decision, severity, who may appeal) stays
 * with the policy pack: changing it changes moderation, not words.
 *
 * Sellers read these texts in every decision, so a change needs a reason, and the audit log keeps
 * the words before and after (`catalogue.rule_code.updated`). It clears the catalogue cache.
 *
 * @phpstan-type RuleTextData array{id: int, code: string, group: string, group_name: string, decision: string, severity: string, fixable: bool, title_en: string, title_si: string, title_ta: string, explanation_en: string, explanation_si: string, explanation_ta: string, fix_hint_en: string|null, fix_hint_si: string|null, fix_hint_ta: string|null, status: string, updated_at: string|null}
 */
interface RuleTextEditor
{
    /**
     * Searches the code and the titles. Filters: `group`, `status`. Sorts: `code`, `updated`.
     *
     * @return TableResult<RuleTextData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return RuleTextData|null */
    public function find(int $id): ?array;

    /**
     * A rule that can be fixed (it has a fix hint) keeps one in each language; one that cannot
     * keeps none.
     *
     * @param  array<string, mixed>  $input  title_*, explanation_*, fix_hint_*
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId, string $reason): void;
}
