<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing the canned replies for the back office (K-L-04; `content.manage`): a sentence in each of
 * the three languages (10 to 500 characters, as a note to the seller is), the rule it is offered
 * with (or any rule), its order. A key names a reply and never changes; nothing is deleted, a reply
 * is retired. Every change is audited (`catalogue.canned_reply.*`) and clears the catalogue cache.
 *
 * @phpstan-type CannedReplyData array{id: int, key: string, rule_code: string|null, text_en: string, text_si: string, text_ta: string, position: int, status: string, updated_at: string|null}
 */
interface CannedReplyEditor
{
    /**
     * Searches the key and the texts. Filters: `rule` (a code, or "any"), `status`. Sorts: `position`, `updated`.
     *
     * @return TableResult<CannedReplyData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return CannedReplyData|null */
    public function find(int $id): ?array;

    /**
     * @param  array<string, mixed>  $input  key, rule_code (or empty), position, text_*
     *
     * @throws ValidationException
     */
    public function create(array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  rule_code (or empty), position, text_*, status
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;
}
