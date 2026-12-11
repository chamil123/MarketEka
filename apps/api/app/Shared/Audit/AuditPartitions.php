<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

/**
 * Monthly partitions of `audit_logs` on MySQL (11 §13). Partition `p202611` holds November 2026
 * (and anything older, for the first one); `pmax` catches anything beyond the last month, so an
 * insert never fails for want of a partition. Partitions are kept ready MONTHS_AHEAD months ahead.
 */
final class AuditPartitions
{
    public const int MONTHS_AHEAD = 3;

    /** The PARTITION BY clause for the table's creation: this month to MONTHS_AHEAD ahead. */
    public static function initialClause(?CarbonImmutable $now = null): string
    {
        $month = ($now ?? CarbonImmutable::now('UTC'))->startOfMonth();
        $partitions = [];
        for ($i = 0; $i <= self::MONTHS_AHEAD; $i++) {
            $partitions[] = self::definition($month->addMonths($i));
        }
        $partitions[] = 'PARTITION pmax VALUES LESS THAN (MAXVALUE)';

        return 'PARTITION BY RANGE COLUMNS(created_at) ('.implode(', ', $partitions).')';
    }

    /**
     * Adds the monthly partitions missing between the last one and MONTHS_AHEAD months from now,
     * by splitting `pmax`. Does nothing on databases without partitions.
     *
     * @return list<string> names of the partitions added
     */
    public static function ensure(Connection $db, ?CarbonImmutable $now = null): array
    {
        if ($db->getDriverName() !== 'mysql') {
            return [];
        }

        $existing = array_map(
            static fn (object $row): string => (string) $row->name,
            $db->select(
                'SELECT PARTITION_NAME AS name FROM information_schema.PARTITIONS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND PARTITION_NAME IS NOT NULL',
                ['audit_logs'],
            ),
        );
        $months = array_values(array_filter($existing, static fn (string $name): bool => preg_match('/^p\d{6}$/', $name) === 1));
        if ($months === [] || ! in_array('pmax', $existing, true)) {
            return [];
        }
        sort($months);

        $last = CarbonImmutable::createFromFormat('Ym', substr((string) end($months), 1), 'UTC')?->startOfMonth();
        $until = ($now ?? CarbonImmutable::now('UTC'))->startOfMonth()->addMonths(self::MONTHS_AHEAD);
        if ($last === null) {
            return [];
        }

        $added = [];
        for ($month = $last->addMonth(); $month <= $until; $month = $month->addMonth()) {
            $db->statement('ALTER TABLE audit_logs REORGANIZE PARTITION pmax INTO ('
                .self::definition($month).', PARTITION pmax VALUES LESS THAN (MAXVALUE))');
            $added[] = self::name($month);
        }

        return $added;
    }

    public static function name(CarbonImmutable $month): string
    {
        return 'p'.$month->format('Ym');
    }

    private static function definition(CarbonImmutable $month): string
    {
        return sprintf("PARTITION %s VALUES LESS THAN ('%s')", self::name($month), $month->addMonth()->format('Y-m-01'));
    }
}
