<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing the wording of the safety advice for the back office (K-4-21, ADM-05; `content.manage`):
 * each topic's title, its short advice (the box on ad pages and in chat) and its checklist ("Before
 * you pay"), in three languages. The topics themselves, and which categories use them, come from
 * the policy pack and the category editor. Every change is audited (`catalogue.safety_notice.updated`)
 * and clears the catalogue cache.
 *
 * @phpstan-type SafetyNoticeData array{id: int, key: string, title_en: string, title_si: string, title_ta: string, short_en: string, short_si: string, short_ta: string, checklist_en: list<string>, checklist_si: list<string>, checklist_ta: list<string>, status: string, categories: int, updated_at: string|null}
 */
interface SafetyNoticeEditor
{
    /**
     * Searches the key and the titles. Sorts: `key`, `updated`.
     *
     * @return TableResult<SafetyNoticeData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return SafetyNoticeData|null */
    public function find(int $id): ?array;

    /**
     * The checklists must have as many items in each language: item 2 in Tamil says what item 2
     * says in English.
     *
     * @param  array<string, mixed>  $input  title_*, short_*, checklist_* (lists)
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;
}
