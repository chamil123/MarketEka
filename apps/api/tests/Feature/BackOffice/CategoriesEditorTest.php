<?php

declare(strict_types=1);

use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Audit\AuditEntry;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The categories editor (K-1-20, ADM-01, 07 §8): rules and posting-form fields are data that
 * content managers change without a developer; the public API sees each change; all audited.
 */
function category(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

/** @return array<string, mixed> */
function rules(Category $category, array $changes = []): array
{
    return [
        'name_en' => $category->name_en, 'name_si' => $category->name_si, 'name_ta' => $category->name_ta,
        'position' => $category->position, 'status' => $category->status, 'allowed_ad_types' => $category->allowed_ad_types,
        'review_mode' => $category->review_mode, 'required_verification' => $category->required_verification,
        'price_required' => $category->price_required,
        'price_min' => $category->price_min_minor === null ? null : $category->price_min_minor / 100,
        'price_max' => $category->price_max_minor === null ? null : $category->price_max_minor / 100,
        'free_active_ads_private' => null, 'ad_lifetime_days' => $category->ad_lifetime_days,
        'photo_min' => $category->photo_min, 'photo_max' => $category->photo_max, 'safety_notice_id' => $category->safety_notice_id,
        ...$changes,
    ];
}

function fieldOf(string $categoryKey, string $attributeKey): CategoryAttribute
{
    return CategoryAttribute::query()
        ->where('category_id', category($categoryKey)->id)
        ->where('attribute_id', Attribute::query()->where('key', $attributeKey)->value('id'))
        ->firstOrFail();
}

it('lists categories in tree order and filters them', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));

    $this->get('/staff/categories')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('categories/Index')
        ->where('categories.total', 90)
        ->where('categories.rows.0.key', 'vehicles')
        ->where('categories.rows.0.depth', 0)
        ->where('categories.rows.1.key', 'vehicles.cars')
        ->where('categories.rows.1.depth', 1));

    $this->get('/staff/categories?filter[top]=vehicles')->assertInertia(fn (Page $page) => $page->where('categories.total', 14));
    $this->get('/staff/categories?filter[status]=hidden')->assertInertia(fn (Page $page) => $page->where('categories.total', 3));
    $this->get('/staff/categories?search=කාර්')->assertInertia(fn (Page $page) => $page->where('categories.rows.0.key', 'vehicles.cars'));
});

it('changes a category\'s rules, in whole rupees, and the posting form shows them', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $cars = category('vehicles.cars');

    $this->get("/staff/categories/{$cars->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('categories/Edit')
        ->where('category.price_min', 50000)
        ->where('category.fields.0.attribute_key', 'condition')
        ->has('choices.attributes'));

    $this->post("/staff/categories/{$cars->id}", rules($cars, [
        'price_min' => 100000, 'ad_lifetime_days' => 30, 'allowed_ad_types' => ['wanted', 'rent', 'sell'],
    ]))->assertRedirect("/staff/categories/{$cars->id}");

    $fresh = category('vehicles.cars');
    expect($fresh->price_min_minor)->toBe(10_000_000)
        ->and($fresh->allowed_ad_types)->toBe(['sell', 'rent', 'wanted'])
        ->and($fresh->ad_lifetime_days)->toBe(30);

    $entry = AuditEntry::query()->where('action', 'catalogue.category.updated')->sole();
    expect($entry->actor_id)->toBe($staff->id)
        ->and($entry->before)->toEqual(['price_min_minor' => 5_000_000, 'ad_lifetime_days' => 60, 'allowed_ad_types' => ['sell', 'wanted']]);

    $form = $this->getJson('/api/v1/categories/cars/form')->assertOk()->json('data.category');
    expect($form['price_min_minor'])->toBe(10_000_000)->and($form['ad_lifetime_days'])->toBe(30);
});

it('checks the rules: a range the right way round, at least one ad type, enough photos', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $cars = category('vehicles.cars');

    $this->from("/staff/categories/{$cars->id}")->post("/staff/categories/{$cars->id}", rules($cars, [
        'price_min' => 900, 'price_max' => 100, 'allowed_ad_types' => [], 'photo_min' => 5, 'photo_max' => 2, 'review_mode' => 'whatever',
    ]));

    $this->get("/staff/categories/{$cars->id}")->assertInertia(fn (Page $page) => $page
        ->where('errors.price_max', 'The highest price field must be at least 900.')
        ->has('errors.allowed_ad_types')
        ->has('errors.photo_max')
        ->has('errors.review_mode'));
    expect(category('vehicles.cars')->price_min_minor)->toBe(5_000_000);
});

it('never retires a category with live subcategories', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $vehicles = category('vehicles');

    $this->from("/staff/categories/{$vehicles->id}")->post("/staff/categories/{$vehicles->id}", rules($vehicles, ['status' => 'retired']));

    expect(category('vehicles')->status)->toBe('active');
});

it('makes a new subcategory hidden, with its parent\'s rules and a copy of another\'s fields', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $vehicles = category('vehicles');
    $motorbikes = category('vehicles.motorbikes');

    $this->get('/staff/categories/new')->assertOk()->assertInertia(fn (Page $page) => $page->component('categories/Create')->has('categories', 90));

    $this->post('/staff/categories/new', [
        'parent_id' => $vehicles->id, 'key' => 'electric_scooters', 'slug' => 'electric-scooters',
        'name_en' => 'Electric scooters', 'name_si' => 'විදුලි ස්කූටර්', 'name_ta' => 'மின்சார ஸ்கூட்டர்கள்',
        'copy_fields_from' => $motorbikes->id,
    ])->assertRedirect();

    $new = category('vehicles.electric_scooters');
    expect($new->status)->toBe('hidden')
        ->and($new->path)->toBe($vehicles->path.$new->id.'/')
        ->and($new->allowed_ad_types)->toBe($vehicles->allowed_ad_types)
        ->and($new->price_min_minor)->toBe($vehicles->price_min_minor)
        ->and($new->fields()->count())->toBe($motorbikes->fields()->count())
        ->and(AuditEntry::query()->whereIn('action', ['catalogue.category.created', 'catalogue.category.fields_copied'])->count())->toBe(2);

    // Hidden: not in the public tree, and no form, until it is made active.
    expect(collect($this->getJson('/api/v1/categories')->json('data'))->firstWhere('key', 'vehicles')['children'])->not->toContain(fn ($c) => $c['key'] === 'vehicles.electric_scooters');
    $this->getJson('/api/v1/categories/electric-scooters/form')->assertNotFound();

    $this->post("/staff/categories/{$new->id}", rules($new, ['status' => 'active']));
    $this->getJson('/api/v1/categories/electric-scooters/form')->assertOk();

    // Keys are unique within the market.
    $this->from('/staff/categories/new')->post('/staff/categories/new', [
        'parent_id' => $vehicles->id, 'key' => 'electric_scooters', 'slug' => 'e-scooters', 'name_en' => 'X', 'name_si' => 'X', 'name_ta' => 'X',
    ]);
    $this->get('/staff/categories/new')->assertInertia(fn (Page $page) => $page->where('errors.key', 'The key vehicles.electric_scooters is already used.'));
});

it('adds a field to a form, sets its rules, and keeps at most three on the card', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $cars = category('vehicles.cars');
    $seats = Attribute::query()->where('key', 'seats')->firstOrFail();

    $this->post("/staff/categories/{$cars->id}/fields", ['attribute_id' => $seats->id])->assertRedirect("/staff/categories/{$cars->id}");
    $field = fieldOf('vehicles.cars', 'seats');
    expect($field->position)->toBe(CategoryAttribute::query()->where('category_id', $cars->id)->max('position'))
        ->and($field->status)->toBe('active');

    $this->from("/staff/categories/{$cars->id}")->post("/staff/categories/{$cars->id}/fields", ['attribute_id' => $seats->id]);
    $this->get("/staff/categories/{$cars->id}")->assertInertia(fn (Page $page) => $page->where('errors.attribute_id', 'The form already has that field.'));

    $this->get("/staff/categories/{$cars->id}/fields/{$field->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('categories/Field')->where('field.attribute_key', 'seats')->where('category.allowed_ad_types', ['sell', 'wanted']));

    $base = ['group' => 'details', 'required_for_types' => ['sell'], 'is_filterable' => true, 'is_sortable' => false, 'status' => 'active'];
    $this->from("/staff/categories/{$cars->id}/fields/{$field->id}")->post("/staff/categories/{$cars->id}/fields/{$field->id}", [...$base, 'show_on_card' => true, 'min' => 2, 'max' => 9]);
    $this->get("/staff/categories/{$cars->id}/fields/{$field->id}")->assertInertia(fn (Page $page) => $page->where('errors.show_on_card', 'Cards show at most 3 fields. Turn one off first.'));

    $this->post("/staff/categories/{$cars->id}/fields/{$field->id}", [...$base, 'required_for_types' => ['sell', 'rent'], 'show_on_card' => false, 'min' => 2, 'max' => 9]);
    $this->get("/staff/categories/{$cars->id}/fields/{$field->id}")->assertInertia(fn (Page $page) => $page->where('errors', fn ($errors) => isset($errors['required_for_types.1']))); // cars are not rented here

    $this->post("/staff/categories/{$cars->id}/fields/{$field->id}", [...$base, 'show_on_card' => false, 'min' => 2, 'max' => 9])->assertRedirect("/staff/categories/{$cars->id}");
    $field->refresh();
    expect($field->is_required)->toBeTrue()
        ->and($field->required_for_types)->toBe(['sell'])
        ->and($field->validation)->toEqual(['min' => 2, 'max' => 9]);

    $form = collect($this->getJson('/api/v1/categories/cars/form')->json('data.fields'))->keyBy('key');
    expect($form['seats']['required_for'])->toBe(['sell'])
        ->and($form['seats']['validation'])->toEqual(['min' => 2, 'max' => 9])
        ->and($form['seats']['filterable'])->toBeTrue();
});

it('moves fields up and down, and keeps fields to their own category', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $cars = category('vehicles.cars');
    $brand = fieldOf('vehicles.cars', 'vehicle_brand');
    $condition = fieldOf('vehicles.cars', 'condition');

    $this->post("/staff/categories/{$cars->id}/fields/{$brand->id}/move", ['direction' => 'up'])->assertRedirect();

    expect(fieldOf('vehicles.cars', 'vehicle_brand')->position)->toBe(1)
        ->and(fieldOf('vehicles.cars', 'condition')->position)->toBe(2)
        ->and(AuditEntry::query()->where('action', 'catalogue.field.moved')->count())->toBe(1);

    $vans = category('vehicles.vans');
    $this->post("/staff/categories/{$vans->id}/fields/{$condition->id}/move", ['direction' => 'down'])->assertNotFound();
    $this->get("/staff/categories/{$vans->id}/fields/{$condition->id}")->assertNotFound();
});

it('previews the saved form as a seller sees it, checked by the same engine', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $cars = category('vehicles.cars');

    $this->get("/staff/categories/{$cars->id}")->assertInertia(fn (Page $page) => $page
        ->missing('preview') // loaded after the page
        ->where('urls.preview', "/staff/categories/{$cars->id}/preview")
        ->loadDeferredProps(fn (Page $reload) => $reload
            ->where('preview.ad_types', ['sell', 'wanted'])
            ->where('preview.fields.1.key', 'vehicle_brand')
            ->where('preview.fields.1.labels.si', 'වෙළඳ නාමය')
            ->where('preview.fields.2.depends_on', 'vehicle_brand')));

    $this->postJson("/staff/categories/{$cars->id}/preview", ['ad_type' => 'wanted', 'locale' => 'si', 'values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'honda_fit']])
        ->assertOk()
        ->assertJsonPath('valid', false)
        ->assertJsonPath('required', ['vehicle_brand'])
        ->assertJsonPath('errors.vehicle_model', 'මාදිලිය තෝරාගත් වෙළඳ නාමය ට අයත් නොවේ.');

    // A hidden category can be previewed before it opens; the public check cannot reach it.
    $services = category('vehicles.services');
    $this->postJson("/staff/categories/{$services->id}/preview", ['ad_type' => $services->allowed_ad_types[0], 'locale' => 'en', 'values' => []])->assertOk();
    $this->postJson('/api/v1/categories/'.$services->slug.'/form/check', ['ad_type' => $services->allowed_ad_types[0], 'values' => []])->assertNotFound();

    $this->postJson("/staff/categories/{$cars->id}/preview", ['ad_type' => 'rent', 'locale' => 'en', 'values' => []])->assertUnprocessable();
});

it('keeps the preview to content managers', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $cars = category('vehicles.cars');

    $this->postJson("/staff/categories/{$cars->id}/preview", ['ad_type' => 'sell', 'locale' => 'en', 'values' => []])->assertForbidden();
});

it('chooses a category\'s icon from the set, audited, and the website sees it', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $animals = category('animals');

    $this->get("/staff/categories/{$animals->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('category.icon', 'dog')
        ->where('choices.icons.0.key', 'car')
        ->has('choices.icons.0.shapes.0.el'));

    // Only a key of the set: staff choose a drawing, they never send one.
    foreach (['<svg onload="x">', 'paw'] as $refused) {
        $this->from("/staff/categories/{$animals->id}")->post("/staff/categories/{$animals->id}", rules($animals, ['icon' => $refused]));
        $this->get("/staff/categories/{$animals->id}")->assertInertia(fn (Page $page) => $page->has('errors.icon'));
    }
    expect(category('animals')->icon)->toBe('dog');

    $this->post("/staff/categories/{$animals->id}", rules($animals, ['icon' => 'sprout']))->assertSessionHasNoErrors();
    $entry = AuditEntry::query()->where('action', 'catalogue.category.updated')->sole();
    expect(category('animals')->icon)->toBe('sprout')
        ->and($entry->actor_id)->toBe($staff->id)
        ->and($entry->before)->toEqual(['icon' => 'dog'])
        ->and($entry->after)->toEqual(['icon' => 'sprout']);

    $tree = collect($this->getJson('/api/v1/categories')->assertOk()->json('data'));
    expect($tree->firstWhere('slug', 'animals')['icon'])->toBe('sprout');

    // None: the website draws the price tag. Left out of the form: kept.
    $this->post("/staff/categories/{$animals->id}", rules($animals, ['icon' => null]))->assertSessionHasNoErrors();
    expect(category('animals')->icon)->toBeNull();
    $this->post("/staff/categories/{$animals->id}", rules(category('animals'), ['ad_lifetime_days' => 45]))->assertSessionHasNoErrors();
    expect(category('animals')->icon)->toBeNull();
});
