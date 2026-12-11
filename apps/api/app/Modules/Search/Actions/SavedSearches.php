<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Search\Contracts\SearchSort;
use App\Modules\Search\Models\SavedSearch;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * A member's saved searches (K-4-12, SRC-06): a results page they want to come back to, and be
 * told of daily when new ads match it (SRC-07). At most `search.saved.max`; the same page is
 * saved once. A saved search keeps the page's address as the API reads it, so its alerts find
 * what the page would (SearchAddress).
 */
final readonly class SavedSearches
{
    public function __construct(private SearchAddress $addresses) {}

    /**
     * Saves a results page; one saved before is given back as it is.
     *
     * @param  array<array-key, mixed>  $address  the API's search parameters
     * @param  string  $path  the results page on the website, without the language ("/ads/kandy/cars?q=axio")
     *
     * @throws ApiException not_found (a category, item or place that does not exist), saved_searches_full (409)
     * @throws ValidationException path
     */
    public function save(int $memberId, array $address, string $path): SavedSearch
    {
        $address = self::clean($address);
        // Read now as the alerts will, so a search that cannot run is never saved.
        $this->addresses->read($address, 1, 1, false, SearchSort::Newest);
        if (preg_match('~^/ads(/[A-Za-z0-9_\-%.]+)*(\?[^\s#]*)?$~', $path) !== 1 || mb_strlen($path) > 500) {
            throw ValidationException::withMessages(['path' => __('validation.regex', ['attribute' => 'path'])]);
        }
        $hash = hash('sha256', (string) json_encode($address));
        $mine = SavedSearch::query()->where('user_id', $memberId);
        $saved = (clone $mine)->where('address_hash', $hash)->first();
        if ($saved !== null) {
            return $saved;
        }
        $max = (int) config('search.saved.max');
        if ((clone $mine)->count() >= $max) {
            throw new ApiException('saved_searches_full', 'search::errors.saved_searches_full', 409, params: ['max' => $max]);
        }

        try {
            return SavedSearch::query()->create([
                'user_id' => $memberId,
                'address' => $address,
                'address_hash' => $hash,
                'path' => $path,
                'alerts' => SavedSearch::DAILY,
            ]);
        } catch (UniqueConstraintViolationException) {
            return (clone $mine)->where('address_hash', $hash)->firstOrFail();
        }
    }

    /** The member's saved search by its public id, or null. */
    public function find(int $memberId, string $publicId): ?SavedSearch
    {
        return SavedSearch::query()->where('user_id', $memberId)->where('public_id', $publicId)->first();
    }

    /** Turns its daily alert on or off. */
    public function alerts(SavedSearch $search, bool $on): SavedSearch
    {
        $search->forceFill(['alerts' => $on ? SavedSearch::DAILY : SavedSearch::OFF])->save();

        return $search;
    }

    /** The member opened it from their list: it is in use (kept past 12 months, K-4-19). */
    public function opened(SavedSearch $search): void
    {
        $search->forceFill(['last_opened_at' => now()])->save();
    }

    public function remove(SavedSearch $search): void
    {
        $search->delete();
    }

    /**
     * The search in words, in a language: the words typed, the brand and model, the category and
     * the place; and how many other filters it has.
     *
     * @return array{q: string, item: list<string>, category: array{slug: string, name: string}|null, place: array{slug: string, name: string}|null, filters: int}
     */
    public function describe(SavedSearch $search, Locale $locale): array
    {
        try {
            ['category' => $category, 'form' => $form, 'path_fields' => $fields, 'place' => $place] = $this->addresses->read($search->address, 1, 1, false, SearchSort::Newest);
        } catch (ApiException) {
            // Its category or place has gone: the words alone.
            return ['q' => (string) ($search->address['q'] ?? ''), 'item' => [], 'category' => null, 'place' => null, 'filters' => 0];
        }
        $item = [];
        $values = isset($search->address['item']) ? explode(',', (string) $search->address['item']) : [];
        foreach ($values as $i => $value) {
            $label = $form?->field($fields[$i] ?? '')?->option($value)?->label($locale);
            if ($label !== null) {
                $item[] = $label;
            }
        }

        return [
            'q' => (string) ($search->address['q'] ?? ''),
            'item' => $item,
            'category' => $category === null ? null : ['slug' => $category->slug, 'name' => $category->name($locale)],
            'place' => $place === null ? null : ['slug' => $place->slug, 'name' => $place->name($locale)],
            'filters' => count(array_diff(array_keys($search->address), SearchAddress::FIXED)),
        ];
    }

    /** The search as one line of words, for a notice: "“axio” · Toyota Axio · Cars · Kandy". */
    public function name(SavedSearch $search, Locale $locale): string
    {
        $about = $this->describe($search, $locale);
        $parts = [
            ...($about['q'] === '' ? [] : ['“'.$about['q'].'”']),
            ...$about['item'],
            ...($about['category'] === null ? [] : [$about['category']['name']]),
            ...($about['place'] === null ? [] : [$about['place']['name']]),
        ];

        return $parts === [] ? (string) __('search::saved.everything', [], $locale->value) : implode(' · ', $parts);
    }

    /**
     * The parameters that make a search, in one order: no page or order, nothing empty, text only.
     * A key is a parameter's name (a numeric one, which PHP keeps as an integer, is dropped).
     *
     * @param  array<array-key, mixed>  $address
     * @return array<string, string>
     */
    public static function clean(array $address): array
    {
        $clean = [];
        foreach ($address as $key => $value) {
            if (! is_string($key) || in_array($key, ['page', 'sort', 'per_page'], true) || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
                continue;
            }
            if (is_int($value) || is_float($value)) {
                $value = (string) $value;
            }
            if (is_string($value) && trim($value) !== '' && mb_strlen($value) <= 200) {
                $clean[$key] = trim($value);
            }
        }
        ksort($clean);

        return array_slice($clean, 0, 30, true);
    }
}
