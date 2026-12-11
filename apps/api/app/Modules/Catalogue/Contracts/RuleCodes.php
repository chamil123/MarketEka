<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * The published posting rules (K-2-18), for the moderation decisions that must name one (BR7),
 * the seller who reads why an ad came back, and the public rules page.
 */
interface RuleCodes
{
    /**
     * Rules in force, in their published order (by group: P, G, C, D, F, A, L).
     *
     * @return list<RuleCodeData>
     */
    public function all(): array;

    /** A rule by its code, retired ones included: old decisions still name them. */
    public function find(string $code): ?RuleCodeData;
}
