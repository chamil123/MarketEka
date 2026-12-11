<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Contracts\CategoryIcons;
use App\Modules\Catalogue\Models\CategoryIcon;
use App\Shared\I18n\Text;
use RuntimeException;

/**
 * Loads the category icon set from data/catalogue/out/icons.json (src/icons.py). Idempotent: an
 * icon is matched by its key; one that left the pack is retired, never deleted. Staff never edit
 * an icon, they only choose one for a category, so this may run at any time without touching
 * their choices (`catalogue:icons`).
 *
 * The pack's build checks the drawings; this checks them again, because the website and the back
 * office draw them: only the elements and attributes of CategoryIcons::SHAPES and PAINT, colours
 * as hex values, numbers as numbers. A file that fails is refused whole.
 */
final class ImportCategoryIcons
{
    private const string VIEW_BOX = '0 0 48 48';

    private const array KEYWORDS = [
        'stroke-linecap' => ['butt', 'round', 'square'],
        'stroke-linejoin' => ['miter', 'round', 'bevel'],
        'fill-rule' => ['nonzero', 'evenodd'],
    ];

    public function __invoke(string $iconsJson): ImportResult
    {
        $pack = json_decode((string) file_get_contents($iconsJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($pack) || ! isset($pack['icons']) || ! is_array($pack['icons']) || $pack['icons'] === []) {
            throw new RuntimeException("{$iconsJson} has no icons");
        }
        if (! in_array(CategoryIcons::FALLBACK, array_column($pack['icons'], 'key'), true)) {
            throw new RuntimeException("{$iconsJson}: the set needs the fallback icon ".CategoryIcons::FALLBACK);
        }

        $result = new ImportResult('category_icons');
        /** @var array<string, CategoryIcon> $existing */
        $existing = CategoryIcon::query()->get()->keyBy('key')->all();
        $seen = [];

        foreach (array_values($pack['icons']) as $position => $row) {
            $key = is_array($row) ? (string) ($row['key'] ?? '') : '';
            $labels = array_map(static fn (string $lang): string => Text::normalize(is_array($row) ? (string) ($row["label_{$lang}"] ?? '') : '', singleLine: true), ['en' => 'en', 'si' => 'si', 'ta' => 'ta']);
            if (preg_match('/^[a-z][A-Za-z]{1,31}$/', $key) !== 1 || in_array('', $labels, true) || ($row['view_box'] ?? null) !== self::VIEW_BOX) {
                throw new RuntimeException("{$iconsJson}: an icon needs a key, its name in en, si and ta, and the view box ".self::VIEW_BOX);
            }

            $model = $existing[$key] ?? new CategoryIcon(['key' => $key]);
            $model->fill([
                'label_en' => $labels['en'],
                'label_si' => $labels['si'],
                'label_ta' => $labels['ta'],
                'view_box' => self::VIEW_BOX,
                'shapes' => self::shapes($iconsJson, $key, $row['shapes'] ?? null),
                'position' => $position,
                'status' => 'active',
            ]);
            $wasCreated = ! $model->exists;
            $wasChanged = $model->isDirty();
            $model->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$key] = true;
        }

        foreach ($existing as $key => $model) {
            if (! isset($seen[$key]) && $model->status !== 'retired') {
                $model->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }

    /**
     * The drawing's shapes, each with only allowed attributes and values.
     *
     * @return list<array<string, string>>
     */
    public static function shapes(string $source, string $key, mixed $rows): array
    {
        if (! is_array($rows) || $rows === [] || ! array_is_list($rows)) {
            throw new RuntimeException("{$source}: icon {$key} has no shapes");
        }

        $shapes = [];
        foreach ($rows as $row) {
            $element = is_array($row) ? ($row['el'] ?? null) : null;
            if (! is_string($element) || ! isset(CategoryIcons::SHAPES[$element])) {
                throw new RuntimeException("{$source}: icon {$key} has a shape that is not one of ".implode(', ', array_keys(CategoryIcons::SHAPES)));
            }
            $shape = ['el' => $element];
            foreach ($row as $name => $value) {
                if ($name === 'el') {
                    continue;
                }
                $name = (string) $name;
                if (! in_array($name, CategoryIcons::SHAPES[$element], true) && ! in_array($name, CategoryIcons::PAINT, true)) {
                    throw new RuntimeException("{$source}: icon {$key}: <{$element}> may not have {$name}");
                }
                if (! is_string($value) || ! self::allowed($name, $value)) {
                    throw new RuntimeException("{$source}: icon {$key}: <{$element}> {$name} has a value that is not allowed");
                }
                $shape[$name] = $value;
            }
            $shapes[] = $shape;
        }

        return $shapes;
    }

    private static function allowed(string $name, string $value): bool
    {
        return match (true) {
            $name === 'fill', $name === 'stroke' => preg_match('/^(#[0-9a-f]{3}|#[0-9a-f]{6}|none)$/', $value) === 1,
            isset(self::KEYWORDS[$name]) => in_array($value, self::KEYWORDS[$name], true),
            $name === 'd' => preg_match('/^[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]+$/', $value) === 1,
            $name === 'points' => preg_match('/^[0-9eE.,\s+-]+$/', $value) === 1,
            default => preg_match('/^-?(\d+(\.\d*)?|\.\d+)$/', $value) === 1,
        };
    }
}
