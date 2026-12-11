<?php

declare(strict_types=1);

namespace App\Shared\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Product analytics (K-4-25; 08 §14): keeps the events config/analytics.php allows, as allowed,
 * and drops everything else without a word to the sender.
 *
 *     $analytics->record([['name' => 'search.click', 'at' => 1764990000000, 'props' => ['position' => 3, 'page' => 1]]], 'web', $anonId);
 *
 * First-party only (12 §1): nothing leaves Marketeka. No account is kept with an event, and no
 * person's words, number or address can be: properties are choices, short keys, yes/no, numbers.
 */
final class Analytics
{
    private const string ANON = '/^[A-Za-z0-9]{16,32}$/';

    private const string SLUG = '/^[a-z0-9][a-z0-9_.\-]{0,63}$/';

    /**
     * Keeps the events it can, and says how many it kept and dropped.
     *
     * @param  list<mixed>  $events  each {name, at (milliseconds since 1970, optional), props}
     * @return array{accepted: int, rejected: int}
     */
    public function record(array $events, string $platform, ?string $anonId): array
    {
        $now = CarbonImmutable::now('UTC');
        $anon = is_string($anonId) && preg_match(self::ANON, $anonId) === 1 ? $anonId : null;
        $platform = in_array($platform, ['web', 'app'], true) ? $platform : 'web';
        $rows = [];

        foreach (array_slice($events, 0, max(1, (int) config('analytics.max_batch', 20))) as $event) {
            $row = is_array($event) ? $this->clean($event, $now) : null;
            if ($row !== null) {
                $rows[] = [...$row, 'received_at' => $now, 'platform' => $platform, 'anon_id' => $anon, 'user_id' => null];
            }
        }
        if ($rows !== []) {
            DB::table('activity_events')->insert(array_map(static fn (array $row): array => [...$row, 'props' => json_encode($row['props'], JSON_UNESCAPED_UNICODE)], $rows));
        }

        return ['accepted' => count($rows), 'rejected' => count($events) - count($rows)];
    }

    /**
     * The event as kept, or null when it may not be: an unknown name, a property of the wrong kind.
     * Unknown properties are left out.
     *
     * @param  array<mixed>  $event
     * @return array{name: string, occurred_at: CarbonImmutable, value: float|null, props: array<string, bool|int|float|string>}|null
     */
    public function clean(array $event, CarbonImmutable $now): ?array
    {
        $name = $event['name'] ?? null;
        // Names hold dots ("search.click"): look them up in the list, not as a config path.
        $definition = is_string($name) ? ((array) config('analytics.events', []))[$name] ?? null : null;
        if (! is_string($name) || ! is_array($definition)) {
            return null;
        }

        $props = [];
        $given = is_array($event['props'] ?? null) ? $event['props'] : [];
        foreach ((array) ($definition['props'] ?? []) as $key => $spec) {
            if (! array_key_exists($key, $given) || $given[$key] === null) {
                continue;
            }
            $value = self::valid($given[$key], (array) $spec);
            if ($value === null) {
                return null;
            }
            $props[(string) $key] = $value;
        }

        $measure = is_string($definition['value'] ?? null) ? ($props[$definition['value']] ?? null) : null;

        return [
            'name' => $name,
            'occurred_at' => self::when($event['at'] ?? null, $now),
            'value' => is_int($measure) || is_float($measure) ? (float) $measure : null,
            'props' => $props,
        ];
    }

    /**
     * The value if it fits the spec, else null.
     *
     * @param  array<int, mixed>  $spec
     */
    private static function valid(mixed $value, array $spec): bool|int|float|string|null
    {
        return match ($spec[0] ?? null) {
            'in' => is_string($value) && in_array($value, (array) ($spec[1] ?? []), true) ? $value : null,
            'slug' => is_string($value) && preg_match(self::SLUG, $value) === 1 ? $value : null,
            'bool' => is_bool($value) ? $value : null,
            'int' => is_int($value) && $value >= (int) $spec[1] && $value <= (int) $spec[2] ? $value : null,
            'number' => (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= $spec[1] && $value <= $spec[2] ? round((float) $value, 3) : null,
            default => null,
        };
    }

    /** When it happened, as the sender says, if that is within the last day; else when it came. */
    private static function when(mixed $milliseconds, CarbonImmutable $now): CarbonImmutable
    {
        if (! is_int($milliseconds) && ! is_float($milliseconds)) {
            return $now;
        }
        $at = CarbonImmutable::createFromTimestampMs((float) $milliseconds, 'UTC');

        return $at < $now->subDay() || $at > $now->addMinutes(5) ? $now : $at;
    }
}
