<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\Import\ImportCategoryIcons;
use App\Modules\Catalogue\Contracts\CategoryIcons;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryIcon;
use App\Modules\Identity\Contracts\StaffRole;
use Illuminate\Support\Facades\Artisan;

/**
 * The category icon set (data/catalogue src/icons): loaded with the catalogue, checked shape by
 * shape, served by key with the request's language, and chosen (never drawn) by staff.
 */
function iconsJson(): string
{
    return config('catalogue.seed_path').'/catalogue/out/icons.json';
}

/** A copy of the pack's icons.json with $change applied, in a temporary file. */
function changedIconsJson(Closure $change): string
{
    $pack = json_decode((string) file_get_contents(iconsJson()), true, flags: JSON_THROW_ON_ERROR);
    $path = tempnam(sys_get_temp_dir(), 'icons');
    file_put_contents($path, json_encode($change($pack), JSON_THROW_ON_ERROR));

    return $path;
}

it('loads the set, and every top category shows one of its icons', function (): void {
    $keys = CategoryIcon::query()->where('status', 'active')->orderBy('position')->pluck('key')->all();

    expect($keys)->toContain('car', 'house', 'dog', CategoryIcons::FALLBACK)
        ->and(Category::query()->whereNull('parent_id')->whereNotIn('icon', $keys)->count())->toBe(0)
        ->and(CategoryIcon::query()->where('key', 'car')->value('label_si'))->toBe('මෝටර් රථය');
});

it('serves the drawings by key, named in the request\'s language', function (): void {
    $icons = $this->getJson('/api/v1/category-icons', ['Accept-Language' => 'ta'])->assertOk()->json('data');
    $car = collect($icons)->firstWhere('key', 'car');

    expect($car['label'])->toBe('கார்')
        ->and($car['view_box'])->toBe('0 0 48 48')
        ->and($car['shapes'])->not->toBeEmpty();

    // Only the elements and attributes the front ends draw.
    foreach ($icons as $icon) {
        foreach ($icon['shapes'] as $shape) {
            expect(CategoryIcons::SHAPES)->toHaveKey($shape['el']);
            $attributes = array_diff(array_keys($shape), ['el', ...CategoryIcons::SHAPES[$shape['el']], ...CategoryIcons::PAINT]);
            expect($attributes)->toBe([]);
        }
    }
});

it('refuses a drawing with anything but flat shapes', function (array $shape): void {
    expect(fn () => ImportCategoryIcons::shapes('icons.json', 'bad', [$shape]))->toThrow(RuntimeException::class);
})->with([
    'a script' => [['el' => 'script', 'd' => 'M0 0']],
    'an image' => [['el' => 'image', 'href' => 'https://example.com/x.png']],
    'an event handler' => [['el' => 'path', 'd' => 'M0 0h4', 'onclick' => 'alert(1)']],
    'a style' => [['el' => 'rect', 'width' => '4', 'height' => '4', 'style' => 'fill:red']],
    'a paint server' => [['el' => 'circle', 'r' => '2', 'fill' => 'url(#g)']],
    'a named colour' => [['el' => 'circle', 'r' => '2', 'fill' => 'red']],
    'words for a number' => [['el' => 'rect', 'width' => 'javascript:1', 'height' => '4']],
    'a link' => [['el' => 'path', 'd' => 'M0 0', 'href' => '#x']],
]);

it('keeps a drawing\'s allowed shapes as they are', function (): void {
    $shape = ['el' => 'path', 'd' => 'M12.5 24.5 17.6 16.8a3.5 3.5 0 0 1 2.9-1.6z', 'fill' => '#dc2626', 'opacity' => '.5', 'stroke-linecap' => 'round'];

    expect(ImportCategoryIcons::shapes('icons.json', 'good', [$shape]))->toBe([$shape]);
});

it('retires an icon that leaves the set, and needs the fallback', function (): void {
    $withoutDog = changedIconsJson(fn (array $pack): array => [...$pack, 'icons' => array_values(array_filter($pack['icons'], fn (array $i): bool => $i['key'] !== 'dog'))]);
    $result = app(ImportCategoryIcons::class)($withoutDog);

    expect($result->retired)->toBe(1)
        ->and(CategoryIcon::query()->where('key', 'dog')->value('status'))->toBe('retired');
    Artisan::call('cache:clear');
    expect(collect($this->getJson('/api/v1/category-icons')->json('data'))->pluck('key'))->not->toContain('dog');

    $withoutTag = changedIconsJson(fn (array $pack): array => [...$pack, 'icons' => array_values(array_filter($pack['icons'], fn (array $i): bool => $i['key'] !== CategoryIcons::FALLBACK))]);
    expect(fn () => app(ImportCategoryIcons::class)($withoutTag))->toThrow(RuntimeException::class, 'fallback');
});

it('loads the icons again after staff have edited the catalogue, keeping their choices', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $vehicles = Category::query()->where('key', 'vehicles')->firstOrFail();
    $this->post("/staff/categories/{$vehicles->id}", [
        'name_en' => $vehicles->name_en, 'name_si' => $vehicles->name_si, 'name_ta' => $vehicles->name_ta, 'icon' => 'motorbike',
        'position' => $vehicles->position, 'status' => $vehicles->status, 'allowed_ad_types' => $vehicles->allowed_ad_types,
        'review_mode' => $vehicles->review_mode, 'required_verification' => $vehicles->required_verification,
        'price_required' => $vehicles->price_required, 'ad_lifetime_days' => $vehicles->ad_lifetime_days,
        'photo_min' => $vehicles->photo_min, 'photo_max' => $vehicles->photo_max, 'safety_notice_id' => $vehicles->safety_notice_id,
    ])->assertSessionHasNoErrors();

    // The whole catalogue would overwrite their work; the icon set alone does not.
    expect(Artisan::call('catalogue:import'))->toBe(1)
        ->and(Artisan::call('catalogue:icons'))->toBe(0)
        ->and(Category::query()->where('key', 'vehicles')->value('icon'))->toBe('motorbike');
});
