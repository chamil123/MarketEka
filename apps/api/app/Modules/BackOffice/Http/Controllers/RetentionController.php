<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\LocalTimes;
use App\Shared\Audit\AuditEntry;
use App\Shared\Retention\Retention;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How long Marketeka keeps each kind of record (K-4-19; 12 §1.10), read from config/retention.php,
 * and what the last nightly run removed. Read only: a period changes in the file, with the privacy
 * notice. For staff who read the audit log (audit.view) [A].
 */
final class RetentionController
{
    public function __construct(private readonly LocalTimes $times) {}

    public function index(): Response
    {
        $last = AuditEntry::query()->where('action', 'retention.run')->orderByDesc('id')->first();
        /** @var array{done?: array<string, int>, failed?: list<string>, unapplied?: list<string>} $summary */
        $summary = (array) ($last->after ?? []);
        $label = static fn (string $key): string => (string) __("backoffice::retention.rules.{$key}");

        return Inertia::render('platform/Retention', [
            'rules' => array_map(fn (string $key): array => [
                'key' => $key,
                'label' => $label($key),
                'period' => self::period((string) config("retention.periods.{$key}")),
                // Removed or emptied by the last run; null when it did not run the rule.
                'last_count' => $last === null ? null : ($summary['done'][$key] ?? null),
            ], Retention::keys()),
            'last_run' => $last === null ? null : [
                'at' => $this->times->dateTime($last->created_at),
                'failed' => array_map($label, $summary['failed'] ?? []),
                'unapplied' => array_map($label, $summary['unapplied'] ?? []),
            ],
        ]);
    }

    /** "30 days" as people read it, in the staff member's language. */
    private static function period(string $value): string
    {
        [$count, $unit] = explode(' ', $value, 2) + [1 => 'days'];

        return trans_choice("backoffice::retention.units.{$unit}", (int) $count, ['count' => (int) $count]);
    }
}
