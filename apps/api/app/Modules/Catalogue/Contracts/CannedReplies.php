<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Canned replies for moderators (K-L-04): ready sentences for the note to the seller, in the three
 * languages, so the seller reads it in theirs. Read from the catalogue cache.
 */
interface CannedReplies
{
    /**
     * The active replies, in their order: those of a rule (`rule_code`) and those for any rule (null).
     *
     * @return list<array{key: string, rule_code: string|null, text: array{en: string, si: string, ta: string}}>
     */
    public function active(): array;
}
