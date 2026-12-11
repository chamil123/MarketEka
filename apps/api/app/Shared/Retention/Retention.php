<?php

declare(strict_types=1);

namespace App\Shared\Retention;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * The retention periods (K-4-19), read from config/retention.php and nowhere else. A module asks
 * for the moment before which a kind of record is no longer kept (`before`), or until when a
 * record made now is kept (`until`). An unknown key is an error, so a typo never keeps data
 * forever.
 */
final class Retention
{
    private const string PATTERN = '/^[1-9]\d* (hours|days|months|years)$/';

    public static function period(string $key): CarbonInterval
    {
        $value = config("retention.periods.{$key}");
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            throw new InvalidArgumentException("config/retention.php has no period [{$key}] in the form \"N days|months|years\"");
        }

        return CarbonInterval::make($value) ?? throw new InvalidArgumentException("Unreadable period [{$key}]");
    }

    /** Records under this rule from before this moment are no longer kept. */
    public static function before(string $key): CarbonImmutable
    {
        return CarbonImmutable::now()->sub(self::period($key));
    }

    /** A record made now under this rule is kept until this moment. */
    public static function until(string $key): CarbonImmutable
    {
        return CarbonImmutable::now()->add(self::period($key));
    }

    /** The period in whole days, for people ("kept for 7 days"). */
    public static function days(string $key): int
    {
        $now = CarbonImmutable::now();

        return (int) round($now->diffInDays($now->add(self::period($key))));
    }

    /**
     * Deletes what the query finds, a thousand rows at a time, so no table is locked for long.
     * Returns how many.
     *
     * @param  EloquentBuilder<covariant Model>|QueryBuilder  $query
     */
    public static function delete(EloquentBuilder|QueryBuilder $query, int $chunk = 1000): int
    {
        $total = 0;
        do {
            $deleted = (int) (clone $query)->limit($chunk)->delete();
            $total += $deleted;
        } while ($deleted >= $chunk);

        return $total;
    }

    /** @return list<string> every key the file names */
    public static function keys(): array
    {
        /** @var array<string, string> $periods */
        $periods = (array) config('retention.periods', []);

        return array_keys($periods);
    }
}
