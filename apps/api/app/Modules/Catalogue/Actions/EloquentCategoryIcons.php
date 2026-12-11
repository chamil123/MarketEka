<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\CategoryIconData;
use App\Modules\Catalogue\Contracts\CategoryIcons;
use App\Modules\Catalogue\Models\CategoryIcon;

/**
 * Icons from the `category_icons` table, kept in the catalogue cache as plain rows (the cache
 * restores only the classes config/cache.php lists).
 */
final class EloquentCategoryIcons implements CategoryIcons
{
    public function active(): array
    {
        /** @var list<array{key: string, label_en: string, label_si: string, label_ta: string, view_box: string, shapes: list<array<string, string>>}> $rows */
        $rows = CatalogueCache::remember('category_icons', static fn (): array => CategoryIcon::query()
            ->where('status', 'active')->orderBy('position')->orderBy('key')->get()
            ->map(static fn (CategoryIcon $icon): array => [
                'key' => $icon->key, 'label_en' => $icon->label_en, 'label_si' => $icon->label_si, 'label_ta' => $icon->label_ta,
                'view_box' => $icon->view_box, 'shapes' => $icon->shapes,
            ])->values()->all());

        return array_map(static fn (array $row): CategoryIconData => new CategoryIconData(
            key: $row['key'],
            labels: ['en' => $row['label_en'], 'si' => $row['label_si'], 'ta' => $row['label_ta']],
            viewBox: $row['view_box'],
            shapes: $row['shapes'],
        ), $rows);
    }

    public function exists(string $key): bool
    {
        foreach ($this->active() as $icon) {
            if ($icon->key === $key) {
                return true;
            }
        }

        return false;
    }
}
