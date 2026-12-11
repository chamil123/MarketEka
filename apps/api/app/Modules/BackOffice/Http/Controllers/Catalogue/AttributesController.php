<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Catalogue;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\Catalogue\Contracts\AttributeEditor;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\FieldGroup;
use App\Shared\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Attributes (the fields forms are built from) and their options, such as brand and model lists
 * (K-1-20, ADM-01, 07 §8; `catalogue.manage`).
 */
final class AttributesController
{
    private const array TEXTS = ['label_en', 'label_si', 'label_ta', 'help_en', 'help_si', 'help_ta', 'group', 'min', 'max', 'is_private'];

    private const array OPTION_TEXTS = ['label_en', 'label_si', 'label_ta', 'aliases', 'position'];

    public function __construct(private readonly AttributeEditor $attributes) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['key', 'label'], filterable: ['type', 'group', 'status'], defaultSort: 'key');

        return Inertia::render('attributes/Index', [
            'attributes' => $this->attributes->table($query)->map(static fn (array $a): array => [
                ...$a,
                'url' => route('backoffice.attributes.edit', $a['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'types' => self::types(),
            'groups' => FieldGroup::values(),
            'statuses' => CatalogueStatus::values(),
            'create' => route('backoffice.attributes.create', absolute: false),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('attributes/Form', [
            'attribute' => null,
            'choices' => [...$this->attributes->choices(), 'types' => self::types(), 'groups' => FieldGroup::values(), 'statuses' => CatalogueStatus::values()],
            'urls' => [
                'submit' => route('backoffice.attributes.store', absolute: false),
                'back' => route('backoffice.attributes.index', absolute: false),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->attributes->create($request->only(['key', 'type', 'units', 'depends_on_attribute_id', ...self::TEXTS]), self::staffId($request));

        return redirect()->route('backoffice.attributes.edit', $id)->with('status', self::saved('created'));
    }

    public function edit(Request $request, int $id): Response
    {
        $attribute = $this->attributes->find($id) ?? abort(404);
        $query = TableQuery::fromRequest($request, sortable: ['position', 'label'], filterable: ['parent', 'status'], defaultSort: 'position');

        return Inertia::render('attributes/Form', [
            'attribute' => [
                ...$attribute,
                'categories' => array_map(static fn (array $c): array => [...$c, 'url' => route('backoffice.categories.edit', $c['id'], false)], $attribute['categories']),
            ],
            'options' => $attribute['has_options'] ? $this->attributes->options($id, $query)->map(static fn (array $o): array => [
                ...$o,
                'url' => route('backoffice.attributes.options.edit', [$id, $o['id']], false),
            ])->toArray() : null,
            'query' => $query->toArray(),
            'parentOptions' => $this->attributes->parentOptions($id),
            'choices' => ['groups' => FieldGroup::values(), 'statuses' => CatalogueStatus::values()],
            'urls' => [
                'submit' => route('backoffice.attributes.update', $id, false),
                'add_option' => $attribute['has_options'] ? route('backoffice.attributes.options.create', $id, false) : null,
                'depends_on' => $attribute['depends_on'] === null ? null : route('backoffice.attributes.edit', $attribute['depends_on']['id'], false),
                'back' => route('backoffice.attributes.index', absolute: false),
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->attributes->find($id) ?? abort(404);
        $this->attributes->update($id, $request->only([...self::TEXTS, 'status']), self::staffId($request));

        return redirect()->route('backoffice.attributes.edit', $id)->with('status', self::saved());
    }

    public function createOption(int $id): Response
    {
        $attribute = $this->attributes->find($id) ?? abort(404);
        if (! $attribute['has_options']) {
            abort(404);
        }

        return Inertia::render('attributes/Option', [
            'attribute' => ['id' => $attribute['id'], 'key' => $attribute['key'], 'label' => $attribute['label_en'], 'depends_on' => $attribute['depends_on']],
            'option' => null,
            'parentOptions' => $this->attributes->parentOptions($id),
            'statuses' => CatalogueStatus::values(),
            'urls' => [
                'submit' => route('backoffice.attributes.options.store', $id, false),
                'back' => route('backoffice.attributes.edit', $id, false),
            ],
        ]);
    }

    public function storeOption(Request $request, int $id): RedirectResponse
    {
        $this->attributes->find($id) ?? abort(404);
        $this->attributes->createOption($id, $request->only(['value', 'parent', ...self::OPTION_TEXTS]), self::staffId($request));

        return redirect()->route('backoffice.attributes.edit', $id)->with('status', self::saved('created'));
    }

    public function editOption(int $id, int $option): Response
    {
        $attribute = $this->attributes->find($id) ?? abort(404);
        $row = $this->attributes->findOption($option);
        if ($row === null || $row['attribute_id'] !== $id) {
            abort(404);
        }

        return Inertia::render('attributes/Option', [
            'attribute' => ['id' => $attribute['id'], 'key' => $attribute['key'], 'label' => $attribute['label_en'], 'depends_on' => $attribute['depends_on']],
            'option' => $row,
            'parentOptions' => [],
            'statuses' => CatalogueStatus::values(),
            'urls' => [
                'submit' => route('backoffice.attributes.options.update', [$id, $option], false),
                'back' => route('backoffice.attributes.edit', $id, false),
            ],
        ]);
    }

    public function updateOption(Request $request, int $id, int $option): RedirectResponse
    {
        $row = $this->attributes->findOption($option);
        if ($row === null || $row['attribute_id'] !== $id) {
            abort(404);
        }
        $this->attributes->updateOption($option, $request->only([...self::OPTION_TEXTS, 'status']), self::staffId($request));

        return redirect()->route('backoffice.attributes.edit', $id)->with('status', self::saved());
    }

    /** @return list<string> */
    private static function types(): array
    {
        return array_map(static fn (AttributeType $t): string => $t->value, AttributeType::cases());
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
