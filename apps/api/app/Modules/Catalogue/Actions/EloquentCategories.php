<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Catalogue\Contracts\VerificationLevel;
use App\Modules\Catalogue\Models\Category;

/**
 * Reads the category table of the default market (it is small: about a hundred rows, cached until
 * the catalogue changes), and answers from it: posting rules, the path of names, and the categories
 * below a category. It reads again when the catalogue's version moves, so a long-lived instance
 * (a controller kept on its route) never answers from an old catalogue.
 */
final class EloquentCategories implements Categories
{
    /** @var array<int, Category>|null */
    private ?array $all = null;

    /** The catalogue version $all was read at: a change by staff reads it again. */
    private int $version = 0;

    public function __construct(private readonly Markets $markets) {}

    public function posting(string $slug): ?PostingRules
    {
        foreach ($this->all() as $category) {
            if ($category->slug === $slug) {
                return $this->rules($category);
            }
        }

        return null;
    }

    public function postingById(int $id): ?PostingRules
    {
        $category = $this->all()[$id] ?? null;

        return $category === null ? null : $this->rules($category);
    }

    public function withDescendants(int $categoryId): array
    {
        $ids = [$categoryId];
        foreach ($this->all() as $category) {
            if ($category->id !== $categoryId && in_array($categoryId, $this->ancestorIds($category), true)) {
                $ids[] = $category->id;
            }
        }

        return $ids;
    }

    public function tops(): array
    {
        $tops = array_values(array_filter($this->all(), static fn (Category $c): bool => $c->parent_id === null));
        usort($tops, static fn (Category $a, Category $b): int => [$a->position, $a->id] <=> [$b->position, $b->id]);

        return array_map(fn (Category $c): PostingRules => $this->rules($c), $tops);
    }

    private function rules(Category $category): PostingRules
    {
        $chain = [...array_map(fn (int $id): Category => $this->all()[$id], array_reverse($this->ancestorIds($category))), $category];
        $open = array_reduce($chain, static fn (bool $open, Category $c): bool => $open && $c->status === CatalogueStatus::Active->value, true);
        $leaf = true;
        foreach ($this->all() as $other) {
            if ($other->parent_id === $category->id && $other->status === CatalogueStatus::Active->value) {
                $leaf = false;
                break;
            }
        }

        return new PostingRules(
            categoryId: $category->id,
            key: $category->key,
            slug: $category->slug,
            path: array_map(static fn (Category $c): array => ['en' => $c->name_en, 'si' => $c->name_si, 'ta' => $c->name_ta], $chain),
            topCategoryId: $chain[0]->id,
            open: $open,
            leaf: $leaf,
            adTypes: array_values(array_filter(array_map(static fn (string $t): ?AdType => AdType::tryFrom($t), $category->allowed_ad_types))),
            reviewMode: ReviewMode::tryFrom($category->review_mode) ?? ReviewMode::AlwaysManual,
            verification: VerificationLevel::tryFrom($category->required_verification) ?? VerificationLevel::Phone,
            priceRequired: $category->price_required,
            priceMinMinor: $category->price_min_minor,
            priceMaxMinor: $category->price_max_minor,
            freeActiveAdsPrivate: $category->free_active_ads_private,
            lifetimeDays: $category->ad_lifetime_days,
            photoMin: $category->photo_min,
            photoMax: $category->photo_max,
            icon: $category->icon,
        );
    }

    /**
     * Parent ids, nearest first.
     *
     * @return list<int>
     */
    private function ancestorIds(Category $category): array
    {
        $ids = [];
        $parent = $category->parent_id;
        while ($parent !== null && isset($this->all()[$parent]) && ! in_array($parent, $ids, true)) {
            $ids[] = $parent;
            $parent = $this->all()[$parent]->parent_id;
        }

        return $ids;
    }

    /** @return array<int, Category> */
    private function all(): array
    {
        if ($this->all === null || $this->version !== CatalogueCache::version()) {
            $this->version = CatalogueCache::version();
            $market = $this->markets->default();
            $rows = CatalogueCache::remember("categories:{$market->code}", static fn () => Category::query()->where('market_id', $market->id)->get()->all());
            $this->all = [];
            foreach ($rows as $row) {
                $this->all[$row->id] = $row;
            }
        }

        return $this->all;
    }
}
