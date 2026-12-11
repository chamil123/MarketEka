<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Models\ListingDraft;
use App\Shared\I18n\Text;
use Illuminate\Validation\ValidationException;

/**
 * A draft's work in progress (K-2-09, LST-03, FR-L4): what the seller has typed on the step they
 * are on, saved as they type, so that nothing is lost to a closed tab or a weak signal, and the ad
 * can be finished on another device. It is not checked against the category's form: that happens
 * when the step is saved (DraftSteps), which then clears it. Only the step's known fields are kept,
 * each within the sizes the step itself allows, text tidied as everywhere (Text::normalize).
 */
final class DraftProgress
{
    /** The steps whose typing is kept: 3 (details) and 4 (place and contact). */
    public const array STEPS = ['details', 'place'];

    /** At most this many field values, each at most this long, or a list of at most this many. */
    private const int VALUES = 80;

    private const int VALUE_LENGTH = 200;

    private const int LIST = 30;

    /** The whole work in progress, as JSON, at most this many bytes. */
    private const int BYTES = 65_536;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the data could not come from the step's form
     */
    public function save(ListingDraft $draft, string $step, array $data): ListingDraft
    {
        $kept = match ($step) {
            'details' => self::details($data),
            'place' => self::place($data),
            default => throw ValidationException::withMessages(['step' => __('validation.in', ['attribute' => 'step'])]),
        };
        if (strlen((string) json_encode($kept)) > self::BYTES) {
            throw ValidationException::withMessages(['data' => __('validation.max.array', ['attribute' => 'data', 'max' => self::BYTES])]);
        }

        $draft->payload = [...$draft->payload, 'progress' => ['step' => $step, 'data' => $kept, 'saved_at' => now()->toIso8601ZuluString()]];
        $draft->save();

        return $draft;
    }

    /** Clears the work in progress of a step once that step is saved for real. */
    public static function clear(ListingDraft $draft, string $step): void
    {
        $payload = $draft->payload;
        if (($payload['progress']['step'] ?? null) === $step) {
            unset($payload['progress']);
            $draft->payload = $payload;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function details(array $data): array
    {
        $values = [];
        $given = is_array($data['values'] ?? null) ? $data['values'] : [];
        if (count($given) > self::VALUES) {
            throw ValidationException::withMessages(['data.values' => __('validation.max.array', ['attribute' => 'values', 'max' => self::VALUES])]);
        }
        foreach ($given as $key => $value) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
                throw ValidationException::withMessages(['data.values' => __('validation.regex', ['attribute' => 'values'])]);
            }
            $values[$key] = self::value($key, $value);
        }

        return [
            'values' => $values,
            'title' => self::text($data['title'] ?? null, 500, true),
            'description' => self::text($data['description'] ?? null, 20_000, false),
            'price' => self::text($data['price'] ?? null, 40, true),
            'price_confirmed' => (bool) ($data['price_confirmed'] ?? false),
            'negotiable' => (bool) ($data['negotiable'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function place(array $data): array
    {
        $phones = is_array($data['phones'] ?? null) ? array_values($data['phones']) : [];
        if (count($phones) > DraftSteps::PHONES_MAX) {
            throw ValidationException::withMessages(['data.phones' => __('validation.max.array', ['attribute' => 'phones', 'max' => DraftSteps::PHONES_MAX])]);
        }

        return [
            'district' => self::text($data['district'] ?? null, 96, true),
            'city' => self::text($data['city'] ?? null, 96, true),
            'phones' => array_map(static fn (mixed $phone): string => (string) self::text($phone, 32, true), $phones),
            'whatsapp' => (bool) ($data['whatsapp'] ?? false),
        ];
    }

    /** A field's value as a form holds it: text, a number, yes or no, a list, or a number with its unit. */
    private static function value(string $key, mixed $value): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_string($value)) {
            return self::text($value, self::VALUE_LENGTH, true);
        }
        if (is_array($value) && array_is_list($value) && count($value) <= self::LIST) {
            return array_map(static fn (mixed $item): mixed => is_scalar($item) ? (is_string($item) ? self::text($item, self::VALUE_LENGTH, true) : $item) : throw self::bad($key), $value);
        }
        if (is_array($value) && array_diff(array_keys($value), ['value', 'unit']) === []) {
            return array_map(static fn (mixed $part): mixed => is_scalar($part) || $part === null ? (is_string($part) ? self::text($part, 40, true) : $part) : throw self::bad($key), $value);
        }

        throw self::bad($key);
    }

    private static function text(mixed $text, int $max, bool $singleLine): ?string
    {
        if ($text === null) {
            return null;
        }
        if (! is_string($text) && ! is_int($text) && ! is_float($text)) {
            throw ValidationException::withMessages(['data' => __('validation.string', ['attribute' => 'data'])]);
        }
        $text = Text::normalize((string) $text, singleLine: $singleLine);
        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages(['data' => __('validation.max.string', ['attribute' => 'data', 'max' => $max])]);
        }

        return $text;
    }

    private static function bad(string $key): ValidationException
    {
        return ValidationException::withMessages(["data.values.{$key}" => __('validation.array', ['attribute' => $key])]);
    }
}
