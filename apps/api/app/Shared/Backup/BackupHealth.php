<?php

declare(strict_types=1);

namespace App\Shared\Backup;

use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Backups on the health dashboard (K-1-06, K-4-22): how old the newest backup is, and how long
 * since a restore drill passed (10: every quarter).
 */
final class BackupHealth implements HealthFigures
{
    public function __construct(private readonly Backups $backups) {}

    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [];
    }

    public function now(): array
    {
        try {
            $newest = $this->backups->list()[0]['created_at'] ?? null;
        } catch (Throwable) {
            $newest = null; // the backup disk cannot be read: no figure
        }
        $drill = $this->backups->lastDrill();

        return [
            'backup.age_hours' => is_string($newest) ? round(CarbonImmutable::parse($newest)->diffInMinutes(CarbonImmutable::now()) / 60, 1) : null,
            'backup.drill_days' => $drill === null ? null : (int) floor($drill->diffInDays(CarbonImmutable::now())),
        ];
    }
}
