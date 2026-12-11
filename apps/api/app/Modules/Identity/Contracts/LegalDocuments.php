<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * The back office's view of the terms of use and the privacy notice (K-1-13). A version starts as
 * a draft, which can be changed; once published it never changes, and members accept it again.
 * Every change is in the audit log; publishing needs a reason.
 *
 * @phpstan-type LegalDocumentData array{id: int, kind: string, version: int, status: string, title_en: string, title_si: string, title_ta: string, body_en: string, body_si: string, body_ta: string, summary_en: string|null, summary_si: string|null, summary_ta: string|null, published_at: string|null, updated_at: string|null, acceptances: int}
 */
interface LegalDocuments
{
    /**
     * Every version of both documents, newest first. Filters: `kind`, `status`. Search: titles.
     *
     * @return TableResult<array{id: int, kind: string, version: int, status: string, title_en: string, published_at: string|null, updated_at: string|null}>
     */
    public function table(TableQuery $query): TableResult;

    /** @return LegalDocumentData|null */
    public function find(int $id): ?array;

    /**
     * The newest version of a document, draft or published.
     *
     * @return LegalDocumentData|null
     */
    public function latest(LegalDocumentKind $kind): ?array;

    /**
     * A new draft version, numbered after the newest version of its kind. Starts from the text of
     * the newest version, when there is one, unless the input gives text.
     *
     * @param  array<string, mixed>  $input  title_*, body_*, summary_* (en, si, ta)
     *
     * @throws ValidationException
     */
    public function draft(LegalDocumentKind $kind, array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  title_*, body_*, summary_* (en, si, ta)
     *
     * @throws ValidationException when the version is already published, or a field is wrong
     */
    public function update(int $id, array $input, int $staffId): void;

    /**
     * Publishes a draft: from now on, members are asked to accept it.
     *
     * @throws ValidationException when it is published already, or an older draft is still waiting
     */
    public function publish(int $id, int $staffId, string $reason): void;
}
