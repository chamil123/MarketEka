<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Http\Localized;
use App\Modules\Catalogue\Http\Resources\FieldResource;
use App\Modules\Catalogue\Models\Category;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

final class CategoryFormController
{
    /**
     * The posting form of a category.
     *
     * Everything the website needs to generate the form (07 §1): the category's rules (price,
     * photos, lifetime, ad types), its safety notice, and its fields with their options. The fields
     * are the same definitions the API checks values against (`.../form/check`).
     *
     * @unauthenticated
     *
     * @throws ModelNotFoundException when the category does not exist or is not open yet
     */
    public function __invoke(Markets $markets, AttributeRules $rules, string $slug): JsonResponse
    {
        $market = $markets->default();

        $form = $rules->form($slug);
        $category = $form === null ? null : Category::query()->with('safetyNotice')->find($form->categoryId);
        if ($form === null || $category === null) {
            throw (new ModelNotFoundException)->setModel(Category::class, [$slug]);
        }

        $notice = $category->safetyNotice;

        return response()->json([
            'data' => [
                'category' => [
                    'key' => (string) $category->key,
                    'slug' => (string) $category->slug,
                    'name' => Localized::text($category, 'name'),
                    /** @var list<AdType> */
                    'ad_types' => array_map(static fn (string $t): AdType => AdType::from($t), $category->allowed_ad_types),
                    'price_required' => (bool) $category->price_required,
                    // Sanity range for the price, in minor units of the market's currency (07 §5).
                    'price_min_minor' => $category->price_min_minor === null ? null : (int) $category->price_min_minor,
                    'price_max_minor' => $category->price_max_minor === null ? null : (int) $category->price_max_minor,
                    'currency' => (string) $market->currency->code,
                    'photo_min' => (int) $category->photo_min,
                    'photo_max' => (int) $category->photo_max,
                    // How long an ad runs, shown before the form (LST-04).
                    'ad_lifetime_days' => (int) $category->ad_lifetime_days,
                    'safety_notice' => $notice === null ? null : [
                        'short' => Localized::text($notice, 'short'),
                        /** @var list<string> */
                        'checklist' => array_values((array) $notice->getAttribute('checklist_'.Locale::current()->value)),
                    ],
                ],
                'fields' => FieldResource::collection($form->fields),
            ],
        ]);
    }
}
