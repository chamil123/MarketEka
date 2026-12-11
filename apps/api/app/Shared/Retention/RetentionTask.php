<?php

declare(strict_types=1);

namespace App\Shared\Retention;

use Closure;

/**
 * A module's part of the nightly retention job (K-4-19). Each module that keeps records with a
 * period implements one and tags it in its provider's register():
 * `$this->app->tag([X::class], RetentionTask::TAG)`. `retention:run` runs every rule on its own,
 * so one that fails does not stop the others, and writes the counts to the audit log.
 */
interface RetentionTask
{
    public const string TAG = 'retention';

    /**
     * The rules, by their key in config/retention.php. Each applies its period and returns how
     * many records it removed or emptied. A rule must be safe to run again.
     *
     * @return array<string, Closure(): int>
     */
    public function rules(): array;
}
