<?php

declare(strict_types=1);

namespace App\Shared\Monitoring;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * What /up asks before it answers 200 (K-1-05): the database answers a query and the cache keeps
 * a value. The uptime service calls /up, so a dead database or cache pages someone even while the
 * web server still answers. The page shows only which one failed; the detail goes to the log.
 */
final class HealthProbe
{
    public function handle(DiagnosingHealth $event): void
    {
        $this->probe('database', static function (): bool {
            DB::select('select 1');

            return true;
        });

        $this->probe('cache', static function (): bool {
            $key = 'health:'.Str::random(12);
            Cache::put($key, 'ok', 10);
            $kept = Cache::get($key) === 'ok';
            Cache::forget($key);

            return $kept;
        });
    }

    /** @param  callable(): bool  $check */
    private function probe(string $name, callable $check): void
    {
        try {
            $ok = $check();
        } catch (Throwable $e) {
            Log::error("Health check: the {$name} does not answer.", ['error' => $e->getMessage()]);
            $ok = false;
        }

        if (! $ok) {
            throw new RuntimeException("The {$name} does not answer.");
        }
    }
}
