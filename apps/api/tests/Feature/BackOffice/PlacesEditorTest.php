<?php

declare(strict_types=1);

use App\Modules\Catalogue\Models\Location;
use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Audit\AuditEntry;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The places editor (K-1-19, ADM-01): content managers keep the place tree and its aliases; the
 * public pickers see the change at once; every change is audited; nothing is deleted.
 */
function place(string $slug): Location
{
    return Location::query()->where('slug', $slug)->firstOrFail();
}

/** @return array<string, mixed> */
function placeInput(Location $place, array $changes = []): array
{
    return [
        'name_en' => $place->name_en, 'name_si' => $place->name_si, 'name_ta' => $place->name_ta,
        'aliases' => $place->aliases, 'postcode' => $place->postcode, 'lat' => $place->lat, 'lng' => $place->lng,
        'status' => $place->status, ...$changes,
    ];
}

it('is open to content managers only', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/places')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/places')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('places/Index')
        ->where('nav.1.items', fn ($items) => collect($items)->pluck('key')->all() === ['categories', 'attributes', 'places', 'synonyms']));
});

it('finds places by any of their names, including aliases and Sinhala', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));

    $this->get('/staff/places?search=Havelock')->assertInertia(fn (Page $page) => $page
        ->where('places.total', 1)
        ->where('places.rows.0.slug', 'colombo-5')
        ->where('places.rows.0.parent', 'Colombo'));
    $this->get('/staff/places?search='.urlencode('කොළඹ 5'))->assertInertia(fn (Page $page) => $page->where('places.rows.0.slug', 'colombo-5'));
    $this->get('/staff/places?filter[level]=district&per_page=50')->assertInertia(fn (Page $page) => $page->where('places.total', 25));
    $this->get('/staff/places?filter[district]=colombo')->assertInertia(fn (Page $page) => $page->where('places.total', 138)); // the district and its 137 towns
});

it('renames a place and edits its aliases, seen by the public picker at once and audited', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $colombo5 = place('colombo-5');
    $this->getJson('/api/v1/locations?parent=colombo', ['X-Locale' => 'en'])->assertOk(); // now cached

    $this->get("/staff/places/{$colombo5->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('places/Form')
        ->where('place.slug', 'colombo-5')
        ->where('place.level', 'city')
        ->where('urls.add_child', "/staff/places/{$colombo5->id}/new"));

    $this->post("/staff/places/{$colombo5->id}", placeInput($colombo5, [
        'name_en' => '  Colombo 5  (Havelock) ',
        'aliases' => ['Havelock Town', 'හැව්ලොක් ටවුන්', 'Havelock Town', ''],
    ]))->assertRedirect("/staff/places/{$colombo5->id}");

    $fresh = place('colombo-5');
    expect($fresh->name_en)->toBe('Colombo 5 (Havelock)')
        ->and($fresh->aliases)->toBe(['Havelock Town', 'හැව්ලොක් ටවුන්'])
        ->and($fresh->getRawOriginal('aliases'))->toContain('හැව්ලොක්'); // stored readable, so search works

    $entry = AuditEntry::query()->where('action', 'catalogue.place.updated')->sole();
    expect($entry->actor_id)->toBe($staff->id)
        ->and(array_keys($entry->after ?? []))->toEqualCanonicalizing(['name_en', 'aliases'])
        ->and($entry->before['name_en'] ?? null)->toBe('Colombo 5');

    $towns = collect($this->getJson('/api/v1/locations?parent=colombo', ['X-Locale' => 'en'])->json('data'));
    expect($towns->firstWhere('slug', 'colombo-5')['name'])->toBe('Colombo 5 (Havelock)');

    // Saving again without a change records nothing.
    $this->post("/staff/places/{$colombo5->id}", placeInput($fresh));
    expect(AuditEntry::query()->where('action', 'catalogue.place.updated')->count())->toBe(1);
});

it('wants all three names and a valid postcode, and says so in the staff member\'s language', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $staff->update(['locale' => 'si']);
    $colombo5 = place('colombo-5');

    $this->from("/staff/places/{$colombo5->id}")->post("/staff/places/{$colombo5->id}", placeInput($colombo5, ['name_ta' => '', 'postcode' => '5']));

    $this->get("/staff/places/{$colombo5->id}")->assertInertia(fn (Page $page) => $page
        ->where('errors.name_ta', 'දෙමළ නම අවශ්‍යයි.')
        ->where('errors.postcode', 'තැපැල් කේතය නිවැරදි ආකෘතියේ නැත.'));
    expect(place('colombo-5')->name_ta)->toBe($colombo5->name_ta);
});

it('retires a place, never one with places still inside', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $colombo = place('colombo');
    $colombo5 = place('colombo-5');

    $this->from("/staff/places/{$colombo->id}")->post("/staff/places/{$colombo->id}", placeInput($colombo, ['status' => 'retired']));
    $this->get("/staff/places/{$colombo->id}")->assertInertia(fn (Page $page) => $page->where('errors.status', 'Retire the places or subcategories inside it first.'));

    $this->post("/staff/places/{$colombo5->id}", placeInput($colombo5, ['status' => 'retired']));
    expect(place('colombo-5')->status)->toBe('retired')
        ->and(collect($this->getJson('/api/v1/locations?parent=colombo')->json('data'))->pluck('slug'))->not->toContain('colombo-5');
});

it('adds a town to a district and an area to a town, with the right level and path', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $colombo = place('colombo');

    $this->get("/staff/places/{$colombo->id}/new")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('places/Form')->where('place', null)->where('parent.child_level', 'city'));

    $this->post("/staff/places/{$colombo->id}/new", [
        'slug' => 'new-town', 'name_en' => 'New Town', 'name_si' => 'නව නගරය', 'name_ta' => 'புதிய நகரம்',
        'aliases' => ['Aluth Nagaraya'], 'postcode' => '', 'lat' => '', 'lng' => '',
    ])->assertRedirect();

    $town = place('new-town');
    expect($town->level)->toBe('city')
        ->and($town->parent_id)->toBe($colombo->id)
        ->and($town->path)->toBe($colombo->path.$town->id.'/')
        ->and(AuditEntry::query()->where('action', 'catalogue.place.created')->sole()->subject_id)->toBe((string) $town->id)
        ->and(collect($this->getJson('/api/v1/locations?parent=colombo')->json('data'))->pluck('slug'))->toContain('new-town');

    // The web address is unique, and an area holds nothing.
    $this->from("/staff/places/{$colombo->id}/new")->post("/staff/places/{$colombo->id}/new", [
        'slug' => 'new-town', 'name_en' => 'X', 'name_si' => 'X', 'name_ta' => 'X', 'aliases' => [],
    ]);
    $this->get("/staff/places/{$colombo->id}/new")->assertInertia(fn (Page $page) => $page->where('errors.slug', 'This web address is already used.'));

    $this->post("/staff/places/{$town->id}/new", ['slug' => 'new-area', 'name_en' => 'A', 'name_si' => 'අ', 'name_ta' => 'அ', 'aliases' => []]);
    $area = place('new-area');
    expect($area->level)->toBe('area');
    $this->get("/staff/places/{$area->id}/new")->assertNotFound();
});
