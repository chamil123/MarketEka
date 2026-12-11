<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;

/**
 * Every module's figures for the health dashboard (K-4-22), merged. See HealthFigures.
 */
final class Health
{
    public function __construct(private readonly Container $app) {}

    /**
     * @return array<string, int|float|null>
     */
    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $figures = [];
        foreach ($this->sources() as $source) {
            $figures = [...$figures, ...$source->over($from, $to)];
        }

        return $figures;
    }

    /**
     * @return array<string, int|float|null>
     */
    public function now(): array
    {
        $figures = [];
        foreach ($this->sources() as $source) {
            $figures = [...$figures, ...$source->now()];
        }

        return $figures;
    }

    /**
     * The median of some values, or null when there are none.
     *
     * @param  array<int|float>  $values
     */
    public static function median(array $values): ?float
    {
        return self::percentile($values, 0.5);
    }

    /**
     * The value below which this share of the values fall (nearest rank), or null when there are none.
     *
     * @param  array<int|float>  $values
     */
    public static function percentile(array $values, float $share): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $rank = (int) max(0, ceil($share * count($values)) - 1);

        return (float) $values[$rank];
    }

    /** A share from 0 to 1, or null when there is nothing to divide. */
    public static function share(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole, 4) : null;
    }

    /** @return iterable<HealthFigures> */
    private function sources(): iterable
    {
        /** @var iterable<HealthFigures> */
        return $this->app->tagged(HealthFigures::TAG);
    }
}
