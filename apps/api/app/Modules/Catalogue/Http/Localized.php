<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http;

use App\Shared\I18n\Locale;
use Collator;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads the request's language from trilingual columns (name_en / name_si / name_ta).
 */
final class Localized
{
    public static function text(Model $model, string $field, ?Locale $locale = null): string
    {
        $locale ??= Locale::current();
        $value = $model->getAttribute("{$field}_{$locale->value}");

        return is_string($value) && $value !== '' ? $value : (string) $model->getAttribute("{$field}_".Locale::fallback()->value);
    }

    public static function nullableText(Model $model, string $field): ?string
    {
        $value = self::text($model, $field);

        return $value === '' ? null : $value;
    }

    /**
     * Sorts by the localised name in the order readers of that language expect (ICU collation).
     *
     * @template T of Model
     *
     * @param  iterable<T>  $models
     * @return list<T>
     */
    public static function sortByName(iterable $models, string $field = 'name'): array
    {
        $locale = Locale::current();
        $collator = new Collator(['en' => 'en_GB', 'si' => 'si_LK', 'ta' => 'ta_LK'][$locale->value]);
        $list = is_array($models) ? array_values($models) : iterator_to_array($models, false);
        usort($list, static fn (Model $a, Model $b): int => (int) $collator->compare(self::text($a, $field, $locale), self::text($b, $field, $locale)));

        return $list;
    }
}
