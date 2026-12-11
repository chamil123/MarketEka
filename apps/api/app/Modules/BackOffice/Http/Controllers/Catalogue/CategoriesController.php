<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Catalogue;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\CategoryEditor;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldGroup;
use App\Modules\Catalogue\Contracts\FieldOption;
use App\Modules\Catalogue\Contracts\FieldUnit;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Catalogue\Contracts\VerificationLevel;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Categories, their rules and the fields of their posting forms (K-1-20, ADM-01, 07 §8;
 * `catalogue.manage`). Staff never edit an ad here: this is the catalogue ads are built from.
 */
final class CategoriesController
{
    private const array RULES = [
        'name_en', 'name_si', 'name_ta', 'icon', 'position', 'status', 'allowed_ad_types', 'review_mode', 'required_verification',
        'price_required', 'price_min', 'price_max', 'free_active_ads_private', 'ad_lifetime_days', 'photo_min', 'photo_max', 'safety_notice_id',
    ];

    public function __construct(
        private readonly CategoryEditor $categories,
        private readonly AttributeRules $rules,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, filterable: ['top', 'status']);

        return Inertia::render('categories/Index', [
            'categories' => $this->categories->table($query)->map(static fn (array $category): array => [
                ...$category,
                'url' => route('backoffice.categories.edit', $category['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'tops' => $this->categories->choices()['parents'],
            'statuses' => CatalogueStatus::values(),
            'create' => route('backoffice.categories.create', absolute: false),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('categories/Create', [
            'parents' => $this->categories->choices()['parents'],
            'categories' => $this->allCategories(),
            'urls' => [
                'submit' => route('backoffice.categories.store', absolute: false),
                'back' => route('backoffice.categories.index', absolute: false),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->categories->create($request->only(['parent_id', 'key', 'slug', 'name_en', 'name_si', 'name_ta', 'copy_fields_from']), self::staffId($request));

        return redirect()->route('backoffice.categories.edit', $id)->with('status', self::saved('created'));
    }

    public function edit(int $id): Response
    {
        $category = $this->categories->find($id) ?? abort(404);
        $choices = $this->categories->choices();
        $used = array_column($category['fields'], 'attribute_id');

        return Inertia::render('categories/Edit', [
            'category' => [
                ...$category,
                'fields' => array_map(static fn (array $field): array => [
                    ...$field,
                    'url' => route('backoffice.categories.fields.edit', [$id, $field['id']], false),
                    'move' => route('backoffice.categories.fields.move', [$id, $field['id']], false),
                ], $category['fields']),
            ],
            'choices' => [
                'statuses' => CatalogueStatus::values(),
                'ad_types' => array_map(static fn (AdType $t): string => $t->value, AdType::cases()),
                'review_modes' => array_map(static fn (ReviewMode $m): string => $m->value, ReviewMode::cases()),
                'verifications' => array_map(static fn (VerificationLevel $v): string => $v->value, VerificationLevel::cases()),
                'safety_notices' => $choices['safety_notices'],
                // The drawings it can show on the website; staff choose one, never draw one.
                'icons' => $choices['icons'],
                // Fields that can still be added to this form.
                'attributes' => array_values(array_filter($choices['attributes'], static fn (array $a): bool => ! in_array($a['id'], $used, true))),
            ],
            // The posting form as a seller sees it (K-1-22), loaded after the page: a form with a
            // long model list is large. It shows the saved form, in any of the three languages.
            'preview' => Inertia::defer(fn (): ?array => $this->previewForm($id)),
            'urls' => [
                'submit' => route('backoffice.categories.update', $id, false),
                'add_field' => route('backoffice.categories.fields.store', $id, false),
                'preview' => route('backoffice.categories.preview', $id, false),
                'parent' => $category['parent'] === null ? null : route('backoffice.categories.edit', $category['parent']['id'], false),
                'back' => route('backoffice.categories.index', absolute: false),
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->categories->find($id) ?? abort(404);
        $this->categories->update($id, $request->only(self::RULES), self::staffId($request));

        return redirect()->route('backoffice.categories.edit', $id)->with('status', self::saved());
    }

    public function addField(Request $request, int $id): RedirectResponse
    {
        $this->categories->find($id) ?? abort(404);
        $this->categories->addField($id, (int) $request->input('attribute_id'), self::staffId($request));

        return redirect()->route('backoffice.categories.edit', $id)->with('status', self::saved('field_added'));
    }

    public function editField(int $id, int $field): Response
    {
        $category = $this->categories->find($id) ?? abort(404);
        $row = collect($category['fields'])->firstWhere('id', $field) ?? abort(404);

        return Inertia::render('categories/Field', [
            'category' => ['id' => $category['id'], 'name' => $category['name_en'], 'allowed_ad_types' => $category['allowed_ad_types']],
            'field' => $row,
            'choices' => ['groups' => FieldGroup::values(), 'statuses' => CatalogueStatus::values()],
            'urls' => [
                'submit' => route('backoffice.categories.fields.update', [$id, $field], false),
                'attribute' => route('backoffice.attributes.edit', $row['attribute_id'], false),
                'back' => route('backoffice.categories.edit', $id, false),
            ],
        ]);
    }

    public function updateField(Request $request, int $id, int $field): RedirectResponse
    {
        $this->ensureField($id, $field);
        $this->categories->updateField($field, $request->only(['group', 'required_for_types', 'is_filterable', 'is_sortable', 'show_on_card', 'min', 'max', 'status']), self::staffId($request));

        return redirect()->route('backoffice.categories.edit', $id)->with('status', self::saved());
    }

    public function moveField(Request $request, int $id, int $field): RedirectResponse
    {
        $this->ensureField($id, $field);
        $this->categories->moveField($field, $request->input('direction') === 'up', self::staffId($request));

        return redirect()->route('backoffice.categories.edit', $id);
    }

    /**
     * Checks values typed into the preview with the rules ads are saved with (K-1-21), with the
     * messages in the language being previewed.
     */
    public function preview(Request $request, int $id): JsonResponse
    {
        $form = $this->rules->formOf($id) ?? abort(404);
        $data = $request->validate([
            'ad_type' => ['required', Rule::enum(AdType::class)],
            'locale' => ['required', Rule::enum(Locale::class)],
            'values' => ['present', 'array'],
        ]);
        $adType = AdType::from($data['ad_type']);
        if (! $form->allows($adType)) {
            throw ValidationException::withMessages(['ad_type' => __('validation.in', ['attribute' => __('catalogue::fields.allowed_ad_types')])]);
        }

        /** @var array<string, mixed> $values */
        $values = $data['values'];
        $check = $this->rules->check($form, $adType, $values, Locale::from($data['locale']));

        return response()->json([
            'valid' => $check->passes(),
            'values' => (object) $check->values,
            'errors' => (object) $check->errors,
            'visible' => $check->visible,
            'required' => $check->required,
        ]);
    }

    /**
     * The form in all three languages, for the preview to draw.
     *
     * @return array{ad_types: list<string>, fields: list<array<string, mixed>>}|null
     */
    private function previewForm(int $id): ?array
    {
        $form = $this->rules->formOf($id);

        return $form === null ? null : self::formArray($form);
    }

    /**
     * @return array{ad_types: list<string>, fields: list<array<string, mixed>>}
     */
    private static function formArray(CategoryForm $form): array
    {
        return [
            'ad_types' => array_map(static fn (AdType $t): string => $t->value, $form->adTypes),
            'fields' => array_map(static fn (FieldDefinition $f): array => [
                'key' => $f->key,
                'type' => $f->type->value,
                'labels' => $f->labels,
                'help' => $f->help,
                'group' => $f->group,
                'units' => array_map(static fn (FieldUnit $u): array => ['key' => $u->key, 'labels' => $u->labels], $f->units),
                'validation' => (object) $f->validation,
                'depends_on' => $f->dependsOn,
                'private' => $f->private,
                'options' => array_map(static fn (FieldOption $o): array => ['value' => $o->value, 'labels' => $o->labels, 'parent' => $o->parent], $f->options),
            ], $form->fields),
        ];
    }

    private function ensureField(int $categoryId, int $fieldId): void
    {
        if ($this->categories->categoryOfField($fieldId) !== $categoryId) {
            abort(404);
        }
    }

    /** @return list<array{id: int, name: string, depth: int}> */
    private function allCategories(): array
    {
        return array_map(
            static fn (array $c): array => ['id' => $c['id'], 'name' => $c['name_en'], 'depth' => $c['depth']],
            $this->categories->table(new TableQuery(perPage: 10_000))->rows,
        );
    }

    private static function staffId(Request $request): int
    {
        return CurrentStaff::of($request)->id ?? abort(403);
    }

    /** @return array{tone: string, message: string} */
    private static function saved(string $what = 'saved'): array
    {
        return ['tone' => 'success', 'message' => __("backoffice::catalogue.{$what}")];
    }
}
