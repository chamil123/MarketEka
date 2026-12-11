<?php

declare(strict_types=1);

namespace App\Shared\Features;

use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Feature flags (K-1-23, ADM-09): runtime switches with defaults in config/features.php and
 * changes stored in `feature_flags`, read on every request from the cache.
 *
 *     if (! $features->enabled('otp_sms')) { ...send by WhatsApp only... }
 *     Route::post(...)->middleware('feature:posting');
 */
final class Features
{
    private const string CACHE_KEY = 'platform:feature_flags';

    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @throws InvalidArgumentException for a flag that config/features.php does not define
     */
    public function enabled(string $key): bool
    {
        $definition = self::definition($key);

        return $this->changes()[$key]['enabled'] ?? $definition['default'];
    }

    /**
     * Every flag with its state, for the back office.
     *
     * @return list<array{key: string, enabled: bool, default: bool, public: bool, updated_at: CarbonImmutable|null, updated_by: int|null}>
     */
    public function all(): array
    {
        $changes = $this->changes();
        $flags = [];
        foreach (self::definitions() as $key => $definition) {
            $flags[] = [
                'key' => $key,
                'enabled' => $changes[$key]['enabled'] ?? $definition['default'],
                'default' => $definition['default'],
                'public' => $definition['public'],
                'updated_at' => isset($changes[$key]['updated_at']) ? CarbonImmutable::parse($changes[$key]['updated_at']) : null,
                'updated_by' => $changes[$key]['updated_by'] ?? null,
            ];
        }

        return $flags;
    }

    /**
     * The flags the website may know, for GET /api/v1/meta.
     *
     * @return array<string, bool>
     */
    public function public(): array
    {
        $public = [];
        foreach (self::definitions() as $key => $definition) {
            if ($definition['public']) {
                $public[$key] = $this->enabled($key);
            }
        }

        return $public;
    }

    /**
     * Turns a flag on or off, with the reason in the audit log (a kill switch is a sensitive action, 12).
     */
    public function set(string $key, bool $enabled, int $staffId, string $reason): void
    {
        $before = $this->enabled($key);
        if ($before === $enabled) {
            return;
        }

        FeatureFlag::query()->updateOrCreate(['key' => $key], ['enabled' => $enabled, 'updated_by' => $staffId]);
        Cache::forget(self::CACHE_KEY);

        $this->audit->record('platform.flag.updated', 'flag', $key, before: ['enabled' => $before], after: ['enabled' => $enabled], reason: $reason, actor: Actor::staff($staffId));
    }

    /**
     * @return array<string, array{enabled: bool, updated_at: string|null, updated_by: int|null}>
     */
    private function changes(): array
    {
        /** @var array<string, array{enabled: bool, updated_at: string|null, updated_by: int|null}> $changes */
        $changes = Cache::rememberForever(self::CACHE_KEY, static function (): array {
            $rows = [];
            foreach (FeatureFlag::query()->get() as $flag) {
                $rows[$flag->key] = ['enabled' => $flag->enabled, 'updated_at' => $flag->updated_at?->toIso8601ZuluString(), 'updated_by' => $flag->updated_by];
            }

            return $rows;
        });

        return $changes;
    }

    /**
     * @return array{default: bool, public: bool}
     */
    private static function definition(string $key): array
    {
        return self::definitions()[$key] ?? throw new InvalidArgumentException("No feature flag [{$key}] in config/features.php");
    }

    /**
     * @return array<string, array{default: bool, public: bool}>
     */
    private static function definitions(): array
    {
        $definitions = [];
        foreach ((array) config('features', []) as $key => $definition) {
            $definitions[(string) $key] = ['default' => (bool) ($definition['default'] ?? false), 'public' => (bool) ($definition['public'] ?? false)];
        }

        return $definitions;
    }
}
