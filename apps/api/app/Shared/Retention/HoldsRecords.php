<?php

declare(strict_types=1);

namespace App\Shared\Retention;

/**
 * Says which records must outlive their period for now (K-4-19; 11 §7, §16 point 5): a
 * conversation or an ad under an open report, and what a legal hold names (K-4-20). A module that
 * can hold records implements it and tags it: `$this->app->tag([X::class], HoldsRecords::TAG)`.
 * The retention rules ask `Holds`, never a module.
 */
interface HoldsRecords
{
    public const string TAG = 'retention-holds';

    /**
     * Of these records, the ids that must be kept for now.
     *
     * @param  string  $type  conversation or listing
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function held(string $type, array $ids): array;

    /**
     * The members held whole (a legal hold, K-4-20): nothing of theirs is deleted or emptied while
     * the hold lasts, and a closed account is not erased. Few at any time.
     *
     * @return list<int>
     */
    public function members(): array;
}
