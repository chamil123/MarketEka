<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;

/**
 * How complete and useful an ad is, from 0 to 100 (K-3-08, 10 §7): search uses it after text
 * relevance and freshness. It is worked out from what the seller gave, never from who the seller
 * is or whether they paid (BR8):
 *
 *   photos       up to `photos_full` photos
 *   fields       the share of the category's public fields that apply and are filled
 *   description  up to `description_full` characters
 *   price        a price is stated
 *
 * The weights are `config/listings.php` `quality` [A]: no data yet says which matters most to
 * buyers. The seller's response rate joins when chat exists (K-5). Stored as `quality_score` when
 * an ad is posted or changed; `php artisan listings:quality` works it out again for every ad.
 */
final class QualityScore
{
    /**
     * @param  array<string, mixed>  $values  the ad's public field values, as stored
     */
    public static function of(?CategoryForm $form, array $values, int $photos, string $description, ?int $priceMinor): int
    {
        /** @var array{photos: int, photos_full: int, fields: int, description: int, description_full: int, price: int} $weights */
        $weights = config('listings.quality');

        $score = $weights['photos'] * min(1, $photos / max(1, $weights['photos_full']))
            + $weights['fields'] * self::filled($form, $values)
            + $weights['description'] * min(1, mb_strlen(trim($description)) / max(1, $weights['description_full']))
            + ($priceMinor !== null ? $weights['price'] : 0);

        return max(0, min(100, (int) round($score)));
    }

    /**
     * The share of the form's public fields that apply to this ad (shown, given the other values)
     * and have a value. A form with none counts as complete.
     *
     * @param  array<string, mixed>  $values
     */
    private static function filled(?CategoryForm $form, array $values): float
    {
        $applies = array_filter($form->fields ?? [], static fn (FieldDefinition $field): bool => ! $field->private && self::shown($field, $values));
        if ($applies === []) {
            return 1.0;
        }
        $filled = array_filter($applies, static fn (FieldDefinition $field): bool => ! in_array($values[$field->key] ?? null, [null, '', []], true));

        return count($filled) / count($applies);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function shown(FieldDefinition $field, array $values): bool
    {
        foreach ($field->visibleWhen ?? [] as $other => $allowed) {
            $value = $values[$other] ?? null;
            if (! is_scalar($value) || ! in_array((string) $value, $allowed, true)) {
                return false;
            }
        }

        return true;
    }
}
