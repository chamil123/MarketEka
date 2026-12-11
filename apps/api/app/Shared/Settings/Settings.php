<?php

declare(strict_types=1);

namespace App\Shared\Settings;

use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Settings (K-1-23, ADM-09): runtime configuration with types and defaults in config/settings.php
 * and changes stored in `settings`.
 *
 *     $settings->get('search_max_page');          // 50
 *     $settings->text('site_notice', Locale::Tamil); // the notice in Tamil, or null
 *
 * Changes come from the back office as flat fields: a trilingual setting arrives as
 * `site_notice_en`, `site_notice_si` and `site_notice_ta`, so each gets its own error.
 */
final class Settings
{
    private const string CACHE_KEY = 'platform:settings';

    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @throws InvalidArgumentException for a setting that config/settings.php does not define
     */
    public function get(string $key): mixed
    {
        $definition = self::definition($key);
        $values = $this->values();

        return array_key_exists($key, $values) ? $values[$key] : $definition['default'];
    }

    /** A trilingual setting in one language (falling back to English), or null when empty. */
    public function text(string $key, Locale $locale): ?string
    {
        $value = $this->get($key);
        if (! is_array($value)) {
            return null;
        }
        $text = $value[$locale->value] ?? $value[Locale::fallback()->value] ?? null;

        return is_string($text) && $text !== '' ? $text : null;
    }

    /**
     * Every setting with its definition and value, for the back office.
     *
     * @return list<array{key: string, type: string, value: mixed, default: mixed, min: int|null, max: int|null}>
     */
    public function all(): array
    {
        $all = [];
        foreach (self::definitions() as $key => $definition) {
            $all[] = ['key' => $key, 'type' => $definition['type'], 'value' => $this->get($key), 'default' => $definition['default'], 'min' => $definition['min'], 'max' => $definition['max']];
        }

        return $all;
    }

    /**
     * The public settings for the website (GET /api/v1/meta), trilingual ones in one language.
     *
     * @return array<string, mixed>
     */
    public function public(Locale $locale): array
    {
        $public = [];
        foreach (self::definitions() as $key => $definition) {
            if ($definition['public']) {
                $public[$key] = $definition['type'] === 'trilingual' ? $this->text($key, $locale) : $this->get($key);
            }
        }

        return $public;
    }

    /**
     * Validates and saves the settings given; each one that changes is recorded in the audit log.
     *
     * @param  array<string, mixed>  $input  flat fields (see the class comment); settings not given keep their value
     *
     * @throws ValidationException
     */
    public function update(array $input, int $staffId): void
    {
        $rules = [];
        $names = [];
        $given = [];
        foreach (self::definitions() as $key => $definition) {
            if ($definition['type'] === 'trilingual') {
                $fields = array_map(static fn (string $code): string => "{$key}_{$code}", Locale::codes());
                if (array_intersect($fields, array_keys($input)) === []) {
                    continue;
                }
                foreach (Locale::all() as $locale) {
                    $field = "{$key}_{$locale->value}";
                    $others = implode(',', array_diff($fields, [$field]));
                    // all three languages or none (CLAUDE.md: every user-facing string in en, si and ta)
                    $rules[$field] = ['nullable', 'string', 'max:'.($definition['max'] ?? 500), "required_with:{$others}"];
                    $names[$field] = __("settings.{$key}.label").' ('.$locale->nativeName().')';
                }
                $given[] = $key;
            } elseif (array_key_exists($key, $input)) {
                if ($definition['type'] === 'email' && is_string($input[$key])) {
                    $input[$key] = trim($input[$key]); // pasted with spaces around it
                }
                $rules[$key] = match ($definition['type']) {
                    'boolean' => ['required', 'boolean'],
                    'email' => ['nullable', 'string', 'email:rfc', 'max:'.($definition['max'] ?? 120)],
                    default => ['required', 'integer', 'min:'.$definition['min'], 'max:'.$definition['max']],
                };
                $names[$key] = __("settings.{$key}.label");
                $given[] = $key;
            }
        }

        $data = Validator::make($input, $rules, [], $names)->validate();

        foreach ($given as $key) {
            $definition = self::definition($key);
            $value = match ($definition['type']) {
                'trilingual' => self::trilingual($key, $data),
                'boolean' => (bool) $data[$key],
                'email' => is_string($data[$key]) && trim($data[$key]) !== '' ? mb_strtolower(trim($data[$key])) : null,
                default => (int) $data[$key],
            };

            $before = $this->get($key);
            if ($before === $value) {
                continue;
            }
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staffId]);
            Cache::forget(self::CACHE_KEY);
            $this->audit->record('platform.setting.updated', 'setting', $key, before: ['value' => $before], after: ['value' => $value], actor: Actor::staff($staffId));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>|null
     */
    private static function trilingual(string $key, array $data): ?array
    {
        $texts = [];
        foreach (Locale::codes() as $code) {
            $texts[$code] = Text::normalize((string) ($data["{$key}_{$code}"] ?? ''), singleLine: true);
        }

        return implode('', $texts) === '' ? null : $texts;
    }

    /**
     * @return array<string, mixed>
     */
    private function values(): array
    {
        /** @var array<string, mixed> $values */
        $values = Cache::rememberForever(self::CACHE_KEY, static fn (): array => Setting::query()->get()->mapWithKeys(static fn (Setting $s): array => [$s->key => $s->value])->all());

        return $values;
    }

    /**
     * @return array{type: string, default: mixed, min: int|null, max: int|null, public: bool}
     */
    private static function definition(string $key): array
    {
        return self::definitions()[$key] ?? throw new InvalidArgumentException("No setting [{$key}] in config/settings.php");
    }

    /**
     * @return array<string, array{type: string, default: mixed, min: int|null, max: int|null, public: bool}>
     */
    private static function definitions(): array
    {
        $definitions = [];
        foreach ((array) config('settings', []) as $key => $definition) {
            $definitions[(string) $key] = [
                'type' => (string) ($definition['type'] ?? 'integer'),
                'default' => $definition['default'] ?? null,
                'min' => isset($definition['min']) ? (int) $definition['min'] : null,
                'max' => isset($definition['max']) ? (int) $definition['max'] : null,
                'public' => (bool) ($definition['public'] ?? false),
            ];
        }

        return $definitions;
    }
}
