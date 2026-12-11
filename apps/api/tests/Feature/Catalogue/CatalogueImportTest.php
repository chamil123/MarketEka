<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\Import\ImportCatalogue;
use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Modules\Catalogue\Models\Location;
use Illuminate\Support\Facades\Artisan;

/**
 * The reviewed seed in data/ (K-0-12, K-0-13, K-0-14) loads completely, links up, and can be
 * loaded again without changing anything.
 */
it('loads the whole seed and links it up', function (): void {
    // seeded once per test process (tests/TestCase.php); loading again must succeed
    expect(Artisan::call('catalogue:import'))->toBe(0);

    expect(Category::query()->count())->toBe(90)
        ->and(Category::query()->where('status', 'hidden')->pluck('key')->sort()->values()->all())->toBe(['jobs', 'services', 'vehicles.services'])
        ->and(Attribute::query()->count())->toBe(136)
        ->and(AttributeOption::query()->count())->toBe(896)
        ->and(CategoryAttribute::query()->count())->toBe(497)
        ->and(Location::query()->where('level', 'province')->count())->toBe(9)
        ->and(Location::query()->where('level', 'district')->count())->toBe(25)
        ->and(Location::query()->where('level', 'city')->count())->toBe(2122);

    // places: paths and aliases
    $colombo5 = Location::query()->where('slug', 'colombo-5')->firstOrFail();
    $district = Location::query()->findOrFail($colombo5->parent_id);
    expect($district->slug)->toBe('colombo')
        ->and($colombo5->path)->toBe("/{$district->parent_id}/{$district->id}/{$colombo5->id}/")
        ->and($colombo5->aliases)->toContain('Havelock Town');

    // categories: rules, prices in minor units, safety notice
    $cars = Category::query()->where('key', 'vehicles.cars')->with('safetyNotice')->firstOrFail();
    expect($cars->slug)->toBe('cars')
        ->and($cars->allowed_ad_types)->toBe(['sell', 'wanted'])
        ->and($cars->price_min_minor)->toBe(50_000 * 100)
        ->and($cars->safetyNotice?->key)->toBe('vehicle')
        // the website's icon: top categories only
        ->and($cars->icon)->toBeNull()
        ->and(Category::query()->whereNull('parent_id')->whereNull('icon')->count())->toBe(0)
        ->and(Category::query()->where('key', 'vehicles')->value('icon'))->toBe('car');

    // dependent options: models belong to their brand
    $axio = AttributeOption::query()->where('value', 'toyota_axio')->firstOrFail();
    expect(AttributeOption::query()->findOrFail($axio->parent_option_id)->value)->toBe('toyota');

    // a fixed field with a per-category subset of its options
    $condition = CategoryAttribute::query()->where('category_id', $cars->id)
        ->whereHas('attribute', fn ($q) => $q->where('key', 'condition'))->firstOrFail();
    expect($condition->options_subset)->toBe(['new', 'used', 'reconditioned'])
        ->and($condition->required_for_types)->toBe(['sell']);
});

it('changes nothing when loaded again', function (): void {
    $before = [Category::query()->max('updated_at'), Location::query()->count(), AttributeOption::query()->count()];

    Artisan::call('catalogue:import');
    $output = Artisan::output();

    expect([Category::query()->max('updated_at'), Location::query()->count(), AttributeOption::query()->count()])->toBe($before)
        ->and($output)->toMatch('/locations\s*\|\s*0\s*\|\s*0\s*\|\s*2156\s*\|\s*0/');
});

it('gives categories unique URL slugs, prefixing only names that would clash', function (): void {
    $slugs = ImportCatalogue::slugs([
        ['key' => 'vehicles', 'parent' => ''],
        ['key' => 'vehicles.parts', 'parent' => 'vehicles'],
        ['key' => 'mobiles', 'parent' => ''],
        ['key' => 'mobiles.parts', 'parent' => 'mobiles'],
        ['key' => 'vehicles.three_wheelers', 'parent' => 'vehicles'],
        ['key' => 'other', 'parent' => ''],
        ['key' => 'home.other', 'parent' => 'home'],
    ]);

    expect($slugs)->toBe([
        'vehicles' => 'vehicles',
        'vehicles.parts' => 'vehicles-parts',
        'mobiles' => 'mobiles',
        'mobiles.parts' => 'mobiles-parts',
        'vehicles.three_wheelers' => 'three-wheelers',
        'other' => 'other',
        'home.other' => 'home-other',
    ]);
});

it('retires a place that left the seed instead of deleting it', function (): void {
    $data = (string) config('catalogue.seed_path');

    // a copy of the seed without one town
    $copy = sys_get_temp_dir().'/marketeka-seed-'.uniqid();
    foreach (['catalogue/out', 'policy/out', 'locations/out'] as $dir) {
        mkdir("{$copy}/{$dir}", recursive: true);
        // Every file the packs write: CSV tables and the JSON the rules come from.
        foreach (glob("{$data}/{$dir}/*") ?: [] as $file) {
            copy($file, "{$copy}/{$dir}/".basename($file));
        }
    }
    $csv = "{$copy}/locations/out/locations.csv";
    file_put_contents($csv, implode("\n", array_filter(
        explode("\n", (string) file_get_contents($csv)),
        static fn (string $line): bool => ! str_starts_with($line, 'akarawita,'),
    )));

    Artisan::call('catalogue:import', ['--data' => $copy]);

    expect(Location::query()->where('slug', 'akarawita')->value('status'))->toBe('retired')
        ->and(Location::query()->where('status', 'active')->count())->toBe(2155);
});
