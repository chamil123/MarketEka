<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Http\Localized;
use App\Modules\Catalogue\Models\Category;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;

/**
 * The price page (K-2-23, PAY-01; 08 MR1, BR2, BR3, BR9; 09 §3 `/{lang}/pricing`): what posting
 * costs and how long an ad runs, from the catalogue as staff keep it. Everything is free at
 * launch (R3: no charges until R2). Paid options join this answer with the Billing module (R2),
 * each at least `notice_days` before anyone pays it.
 */
final class PricingController
{
    /**
     * What things cost, in the request's language.
     *
     * @unauthenticated
     */
    public function __invoke(Markets $markets): JsonResponse
    {
        $market = $markets->default();
        $locale = Locale::current();

        /** @var list<array{id: int, parent_id: int|null, days: int, name: string}> $categories */
        $categories = CatalogueCache::remember("pricing:{$market->code}:{$locale->value}", static fn (): array => Category::query()
            ->where('market_id', $market->id)->where('status', 'active')
            ->orderBy('position')->get()
            ->map(static fn (Category $category): array => [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'days' => $category->ad_lifetime_days,
                'name' => Localized::text($category, 'name', $locale),
            ])->values()->all());

        // The categories one posts in: those without open subcategories.
        $parents = array_flip(array_filter(array_column($categories, 'parent_id')));
        $leaves = array_values(array_filter($categories, static fn (array $c): bool => ! isset($parents[$c['id']])));

        $byDays = [];
        foreach ($leaves as $leaf) {
            $byDays[$leaf['days']][] = $leaf['name'];
        }
        uasort($byDays, static fn (array $a, array $b): int => count($b) <=> count($a));
        $usual = (int) (array_key_first($byDays) ?? 60);

        $exceptions = [];
        foreach ($byDays as $days => $names) {
            if ((int) $days !== $usual) {
                $exceptions[] = ['days' => (int) $days, 'categories' => array_values(array_unique($names))];
            }
        }

        return response()->json([
            'data' => [
                // Posting, renewing, chat, calls and alerts are free for everyone (BR2).
                'free' => true,
                // The currency prices will be in.
                'currency' => (string) $market->currency->code,
                // How long most ads run once live (BR3); renewing is free.
                'lifetime_days' => $usual,
                /** @var list<array{days: int, categories: list<string>}> Categories whose ads run for another time (rentals: 30 days). */
                'exceptions' => $exceptions,
                // A price is published this many days before it applies (BR9).
                'notice_days' => (int) config('catalogue.price_notice_days', 30),
            ],
        ]);
    }
}
