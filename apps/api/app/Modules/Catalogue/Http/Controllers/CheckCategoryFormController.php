<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Models\Category;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CheckCategoryFormController
{
    /**
     * Checks an ad's field values against a category's posting form.
     *
     * The same rules the API applies when an ad is saved (K-1-21, 07 §5), so the website can show
     * every problem while the seller types. The answer is a report, not an error, so a form can
     * show all of it at once: whether the values are `valid`, the clean `values` as they would be
     * stored, one message per field in `errors` (in the request's language), and which fields are
     * `visible` and `required` for these values and this ad type.
     *
     * @unauthenticated
     *
     * @throws ModelNotFoundException when the category does not exist or is not open yet
     * @throws ValidationException when the ad type is not one the category allows
     */
    public function __invoke(Request $request, AttributeRules $rules, string $slug): JsonResponse
    {
        $form = $rules->form($slug) ?? throw (new ModelNotFoundException)->setModel(Category::class, [$slug]);

        $data = $request->validate([
            // The kind of ad: one of the category's ad_types.
            'ad_type' => ['required', Rule::enum(AdType::class)],
            /** @var array<string, mixed> Field key => value as typed or chosen. A number in one of several units: {"value": 1.5, "unit": "acre"}. A map point: {"lat": 6.9, "lng": 79.86}. */
            'values' => ['present', 'array'],
        ]);

        $adType = AdType::from($data['ad_type']);
        if (! $form->allows($adType)) {
            throw ValidationException::withMessages(['ad_type' => __('validation.in', ['attribute' => __('catalogue::fields.allowed_ad_types')])]);
        }

        /** @var array<string, mixed> $values */
        $values = $data['values'];
        $check = $rules->check($form, $adType, $values);

        return response()->json([
            'data' => [
                'valid' => $check->passes(),
                /** @var array<string, mixed> The values as they would be stored, for the fields that are shown and valid. */
                'values' => (object) $check->values,
                /** @var array<string, string> One message per field with a problem. */
                'errors' => (object) $check->errors,
                /** @var array<string, string> The same problems as stable codes (required, too_large, wrong_parent...). */
                'codes' => (object) $check->codes,
                // Keys of the fields shown for these values.
                'visible' => $check->visible,
                // Keys of the fields required for this ad type and these values.
                'required' => $check->required,
            ],
        ]);
    }
}
