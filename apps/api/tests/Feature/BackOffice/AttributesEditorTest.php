<?php

declare(strict_types=1);

use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The fields editor (K-1-20, ADM-01, 07 §8): attributes and their options, such as brand and
 * model lists, in three languages; keys, types and option values never change.
 */
function attribute(string $key): Attribute
{
    return Attribute::query()->where('key', $key)->firstOrFail();
}

function option(string $attributeKey, string $value): AttributeOption
{
    return AttributeOption::query()->where('attribute_id', attribute($attributeKey)->id)->where('value', $value)->firstOrFail();
}

/** @return array<string, mixed> */
function attributeInput(Attribute $attribute, array $changes = []): array
{
    return [
        'label_en' => $attribute->label_en, 'label_si' => $attribute->label_si, 'label_ta' => $attribute->label_ta,
        'help_en' => $attribute->help_en, 'help_si' => $attribute->help_si, 'help_ta' => $attribute->help_ta,
        'group' => $attribute->group, 'min' => $attribute->validation['min'] ?? null, 'max' => $attribute->validation['max'] ?? null,
        'is_private' => $attribute->is_private, 'status' => $attribute->status, ...$changes,
    ];
}

it('lists fields with filters, and shows where one is used', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));

    $this->get('/staff/attributes?filter[type]=dependent_select')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('attributes/Index')
        ->where('attributes.total', 4)
        ->where('attributes.rows.0.key', 'mobile_model'));

    $mileage = attribute('mileage_km');
    $this->get("/staff/attributes/{$mileage->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('attributes/Form')
        ->where('attribute.type', 'integer')
        ->where('attribute.units', ['km'])
        ->where('attribute.has_options', false)
        ->where('options', null)
        ->where('attribute.categories', fn ($categories) => collect($categories)->pluck('key')->contains('vehicles.cars')));
});

it('makes a new number field, in three languages, with a range', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $base = [
        'key' => 'charger_watts', 'type' => 'integer', 'label_en' => 'Charger power', 'label_si' => 'චාජර් බලය', 'label_ta' => 'சார்ஜர் திறன்',
        'group' => 'details', 'units' => [], 'min' => 0, 'max' => 240, 'is_private' => false,
        'help_en' => null, 'help_si' => null, 'help_ta' => null, 'depends_on_attribute_id' => null,
    ];

    // Help in one language only is refused, and so is a dependency for a plain number.
    $this->from('/staff/attributes/new')->post('/staff/attributes/new', [...$base, 'help_en' => 'From the phone settings', 'depends_on_attribute_id' => attribute('vehicle_brand')->id]);
    $this->get('/staff/attributes/new')->assertInertia(fn (Page $page) => $page
        ->has('errors.help_si')->has('errors.help_ta')->has('errors.depends_on_attribute_id'));

    $this->post('/staff/attributes/new', $base)->assertRedirect();
    $created = attribute('charger_watts');
    expect($created->validation)->toEqual(['min' => 0, 'max' => 240])
        ->and($created->allowed_units)->toBe([])
        ->and($created->status)->toBe('active')
        ->and(AuditEntry::query()->where('action', 'catalogue.attribute.created')->sole()->subject_id)->toBe((string) $created->id);

    $this->from('/staff/attributes/new')->post('/staff/attributes/new', $base);
    $this->get('/staff/attributes/new')->assertInertia(fn (Page $page) => $page->where('errors.key', 'This key is already used.'));
});

it('relabels a field, and the posting form shows the new label', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $mileage = attribute('mileage_km');

    $this->post("/staff/attributes/{$mileage->id}", attributeInput($mileage, ['label_en' => 'Odometer', 'max' => 2000000]))->assertRedirect();

    $fields = collect($this->getJson('/api/v1/categories/cars/form', ['X-Locale' => 'en'])->json('data.fields'))->keyBy('key');
    expect($fields['mileage_km']['label'])->toBe('Odometer')
        ->and(attribute('mileage_km')->validation['max'])->toBe(2000000);
});

it('keeps a field in use, or on every ad, from being retired', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $mileage = attribute('mileage_km');
    $condition = attribute('condition');

    $this->from("/staff/attributes/{$mileage->id}")->post("/staff/attributes/{$mileage->id}", attributeInput($mileage, ['status' => 'retired']));
    $this->get("/staff/attributes/{$mileage->id}")->assertInertia(fn (Page $page) => $page->where('errors.status', fn (string $m) => str_starts_with($m, 'This field is in the forms of')));

    $this->from("/staff/attributes/{$condition->id}")->post("/staff/attributes/{$condition->id}", attributeInput($condition, ['status' => 'hidden']));
    $this->get("/staff/attributes/{$condition->id}")->assertInertia(fn (Page $page) => $page->where('errors.status', 'This field is on every ad, so it cannot be hidden or retired.'));

    expect(attribute('mileage_km')->status)->toBe('active')->and(attribute('condition')->status)->toBe('active');
});

it('lists a model list by brand and adds a model under its brand', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $models = attribute('vehicle_model');

    $this->get("/staff/attributes/{$models->id}?filter[parent]=toyota&per_page=100")->assertInertia(fn (Page $page) => $page
        ->where('options.rows', fn ($rows) => collect($rows)->pluck('parent')->unique()->values()->all() === ['Toyota'])
        ->where('parentOptions', fn ($brands) => collect($brands)->pluck('value')->contains('toyota')));

    $input = ['parent' => 'toyota', 'value' => 'toyota_bz4x', 'label_en' => 'bZ4X', 'label_si' => 'bZ4X', 'label_ta' => 'bZ4X', 'aliases' => ['bz4x', '', 'bz4x'], 'position' => null];

    $this->from("/staff/attributes/{$models->id}/options/new")->post("/staff/attributes/{$models->id}/options/new", [...$input, 'value' => 'bz4x']);
    $this->get("/staff/attributes/{$models->id}/options/new")->assertInertia(fn (Page $page) => $page->where('errors.value', "A model's value starts with its brand's value: toyota_"));

    $this->post("/staff/attributes/{$models->id}/options/new", $input)->assertRedirect("/staff/attributes/{$models->id}");
    $model = option('vehicle_model', 'toyota_bz4x');
    expect($model->parent_option_id)->toBe(option('vehicle_brand', 'toyota')->id)
        ->and($model->aliases)->toBe(['bz4x'])
        ->and(AuditEntry::query()->where('action', 'catalogue.option.created')->count())->toBe(1);

    $fields = collect($this->getJson('/api/v1/categories/cars/form')->json('data.fields'))->keyBy('key');
    expect(collect($fields['vehicle_model']['options'])->firstWhere('value', 'toyota_bz4x'))->toBe(['value' => 'toyota_bz4x', 'label' => 'bZ4X', 'parent' => 'toyota']);
});

it('relabels and retires an option, keeping Sinhala aliases readable', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $models = attribute('vehicle_model');
    $axio = option('vehicle_model', 'toyota_axio');

    $this->get("/staff/attributes/{$models->id}/options/{$axio->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('attributes/Option')->where('option.value', 'toyota_axio')->where('option.parent.value', 'toyota'));

    $this->post("/staff/attributes/{$models->id}/options/{$axio->id}", [
        'label_en' => 'Axio', 'label_si' => 'ඇක්සියෝ', 'label_ta' => 'ஆக்சியோ', 'aliases' => ['ඇක්සියෝ', 'axio hybrid'], 'position' => 3, 'status' => 'retired',
    ])->assertRedirect();

    $fresh = option('vehicle_model', 'toyota_axio');
    expect($fresh->status)->toBe('retired')
        ->and($fresh->aliases)->toBe(['ඇක්සියෝ', 'axio hybrid'])
        ->and($fresh->getRawOriginal('aliases'))->toContain('ඇක්සියෝ');

    // An option of another field is not reachable through this one.
    $this->get('/staff/attributes/'.attribute('fuel')->id."/options/{$axio->id}")->assertNotFound();
    $this->get('/staff/attributes/'.attribute('mileage_km')->id.'/options/new')->assertNotFound();
});

it('refuses to reload the seed over staff edits, unless forced', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $mileage = attribute('mileage_km');
    $this->post("/staff/attributes/{$mileage->id}", attributeInput($mileage, ['label_en' => 'Odometer']));

    expect(Artisan::call('catalogue:import'))->toBe(1)
        ->and(attribute('mileage_km')->label_en)->toBe('Odometer');

    expect(Artisan::call('catalogue:import', ['--force' => true]))->toBe(0)
        ->and(attribute('mileage_km')->label_en)->not->toBe('Odometer');
});

it('reloads only the photo hints over staff edits (catalogue:vision, D29)', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $mileage = attribute('mileage_km');
    $this->post("/staff/attributes/{$mileage->id}", attributeInput($mileage, ['label_en' => 'Odometer']));
    // Hints the pack has since changed.
    attribute('colour')->update(['vision_prompt' => null]);
    option('vehicle_model', 'toyota_aqua')->update(['implies' => ['fuel' => 'petrol']]);

    expect(Artisan::call('catalogue:vision'))->toBe(0)
        ->and(Artisan::output())->toMatch('/attributes\s*\|\s*0\s*\|\s*1\s*\|\s*139\s*\|\s*0/')
        ->and(attribute('colour')->vision_prompt)->toBe('a photo of a {} vehicle')
        ->and(option('vehicle_model', 'toyota_aqua')->implies)->toBe(['fuel' => 'hybrid', 'transmission' => 'automatic', 'body_type' => 'hatchback'])
        // Everything else staff edited stays.
        ->and(attribute('mileage_km')->label_en)->toBe('Odometer');
});
