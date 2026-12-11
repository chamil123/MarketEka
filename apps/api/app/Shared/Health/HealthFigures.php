<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Carbon\CarbonImmutable;

/**
 * A module's figures for the health dashboard (K-4-22, ADM-08; 08 §2 O2, O4, §14). A module that
 * has figures implements it and tags it: `$this->app->tag([X::class], HealthFigures::TAG)`. The
 * back office asks `Health`, never a module, and names each figure in three languages.
 *
 * Figures are counts, minutes or shares (0 to 1). A figure that cannot be given is null: nothing
 * to measure yet (no decisions in the period), or records no longer kept (sign-in codes after 30
 * days). Keys are the module's own, dotted: `ads.submitted`, `review.median_minutes`.
 */
interface HealthFigures
{
    public const string TAG = 'health';

    /**
     * What happened in the period, from `$from` up to `$to` (UTC).
     *
     * @return array<string, int|float|null>
     */
    public function over(CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * How things stand now: what is waiting, and for how long.
     *
     * @return array<string, int|float|null>
     */
    public function now(): array;
}
