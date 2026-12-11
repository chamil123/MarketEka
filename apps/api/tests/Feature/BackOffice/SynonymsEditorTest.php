<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\SearchSynonyms;
use App\Modules\Catalogue\Events\SynonymsChanged;
use App\Modules\Catalogue\Models\SearchSynonym;
use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The search synonym editor (K-3-04, ADM-10): content managers keep the dictionary, loaded first
 * from data/catalogue. A save is audited, reaches the dictionary search reads at once, and tells
 * search; nothing is deleted.
 */
function synonymGroup(string $term): SearchSynonym
{
    return SearchSynonym::query()->where('term', $term)->firstOrFail();
}

it('lists the first lists from the pack, for content managers only', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/synonyms')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/synonyms?search='.urlencode('ගෙදර'))->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('synonyms/Index')
        ->where('synonyms.total', 1)
        ->where('synonyms.rows.0.term', 'house')
        ->where('synonyms.rows.0.scope', 'category')
        ->where('synonyms.rows.0.url', '/staff/synonyms/'.synonymGroup('house')->id));
    $this->get('/staff/synonyms?filter[scope]=brand&per_page=50')->assertInertia(fn (Page $page) => $page
        ->where('synonyms.rows', fn ($rows) => collect($rows)->every(fn (array $row): bool => $row['scope'] === 'brand') && collect($rows)->contains('term', 'Suzuki')));
});

it('adds a group, tidying its lines, audited and told to search', function (): void {
    Event::fake([SynonymsChanged::class]);
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/synonyms/new')->assertOk()->assertInertia(fn (Page $page) => $page->component('synonyms/Form')->where('synonym', null));

    $this->post('/staff/synonyms/new', [
        'term' => '  Generator ',
        'equivalents' => ['ජනක යන්ත්‍රය', '', 'generator', 'ஜெனரேட்டர்', 'ජනක යන්ත්‍රය', 'genarator'],
        'scope' => 'category',
    ])->assertRedirect();

    $group = synonymGroup('Generator');
    expect($group->equivalents)->toBe(['ජනක යන්ත්‍රය', 'ஜெனரேட்டர்', 'genarator'])
        ->and($group->getRawOriginal('equivalents'))->toContain('ජනක')
        ->and(AuditEntry::query()->where('action', 'catalogue.synonym.created')->where('actor_id', $staff->id)->exists())->toBeTrue()
        ->and(collect(app(SearchSynonyms::class)->active())->firstWhere('term', 'Generator')?->equivalents)->toBe($group->equivalents);
    Event::assertDispatchedTimes(SynonymsChanged::class, 1);
});

it('changes and retires a group; refuses a term twice, or one with nothing equal to it', function (): void {
    Event::fake([SynonymsChanged::class]);
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $house = synonymGroup('house');

    $this->post("/staff/synonyms/{$house->id}", ['term' => 'car', 'equivalents' => ['vehicle'], 'scope' => 'category', 'status' => 'active']);
    $this->get("/staff/synonyms/{$house->id}")->assertInertia(fn (Page $page) => $page->where('errors.term', 'This term is already used.'));
    $this->post("/staff/synonyms/{$house->id}", ['term' => 'house', 'equivalents' => ['house', ''], 'scope' => 'category', 'status' => 'active']);
    $this->get("/staff/synonyms/{$house->id}")->assertInertia(fn (Page $page) => $page->where('errors.equivalents', 'The equivalents field is required.'));
    Event::assertNotDispatched(SynonymsChanged::class);

    $this->post("/staff/synonyms/{$house->id}", ['term' => 'house', 'equivalents' => $house->equivalents, 'scope' => 'category', 'status' => 'retired'])
        ->assertRedirect("/staff/synonyms/{$house->id}");
    expect(synonymGroup('house')->status)->toBe('retired')
        ->and(collect(app(SearchSynonyms::class)->active())->pluck('term'))->not->toContain('house')
        ->and(AuditEntry::query()->where('action', 'catalogue.synonym.updated')->sole()->after)->toBe(['status' => 'retired']);
    Event::assertDispatchedTimes(SynonymsChanged::class, 1);

    // Saving it again unchanged records and tells nothing.
    $this->post("/staff/synonyms/{$house->id}", ['term' => 'house', 'equivalents' => $house->equivalents, 'scope' => 'category', 'status' => 'retired']);
    expect(AuditEntry::query()->where('action', 'catalogue.synonym.updated')->count())->toBe(1);
    Event::assertDispatchedTimes(SynonymsChanged::class, 1);
});

it('keeps the dictionary of staff: the import refuses to overwrite it', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $car = synonymGroup('car');
    $this->post("/staff/synonyms/{$car->id}", ['term' => 'car', 'equivalents' => [...$car->equivalents, 'motor car'], 'scope' => 'category', 'status' => 'active']);

    $this->artisan('catalogue:import')->assertFailed();
    expect(synonymGroup('car')->equivalents)->toContain('motor car');
});
