<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\I18n\Text;
use App\Shared\Media\CleanImage;
use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sample ads for measuring the public pages (K-3-19, apps/web/perf/RESULTS.md): live ads in
 * three languages and four categories, in Colombo and Kandy, each with three photos put through
 * the real photo pipeline (three sizes, WebP). Never for production: it refuses to run there.
 *
 *   PERF_PHOTOS=<folder of JPEG photos> php artisan db:seed --class=PerformanceSampleSeeder
 *
 * Run it on a database of its own (the run's DB_DATABASE and MEDIA_ROOT), not a working one.
 */
final class PerformanceSampleSeeder extends Seeder
{
    /** [category slug, ad type, title, description, field values] */
    private const array ADS = [
        ['cars', 'sell', 'Toyota Axio 2017, one owner', 'Well kept, full service record at the agent. Leasing cleared. Located in Nugegoda.', ['condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'year_made' => 2017, 'fuel' => 'petrol', 'mileage_km' => 85000]],
        ['cars', 'sell', 'ටොයොටා ඇක්සියෝ 2016 විකිණීමට', 'හොඳ තත්ත්වයේ පවතී. කි.මී. 92,000 ධාවනය කර ඇත. පළමු අයිතිකරු. ඉක්මනින් විකිණීමට.', ['condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'year_made' => 2016, 'fuel' => 'hybrid', 'mileage_km' => 92000]],
        ['cars', 'sell', 'ஹோண்டா வெசல் 2018 விற்பனைக்கு', 'நல்ல நிலையில் உள்ளது. 64,000 கி.மீ. ஓடியது. முதல் உரிமையாளர். உடனடி விற்பனைக்கு.', ['condition' => 'used', 'vehicle_brand' => 'honda', 'vehicle_model' => 'honda_vezel', 'year_made' => 2018, 'fuel' => 'hybrid', 'mileage_km' => 64000]],
        ['land-sale', 'sell', 'මහනුවර පර්චස් 12 ඉඩමක් විකිණීමට', 'පර්චස් 12 ක හිස් ඉඩම. පැහැදිලි ඔප්පු. ප්‍රධාන පාරට ආසන්නයි. ජලය සහ විදුලිය ඇත.', []],
        ['houses-rent', 'rent', 'கண்டியில் 3 அறைகள் கொண்ட வீடு வாடகைக்கு', '3 படுக்கையறைகள், 2 குளியலறைகள், வாகன தரிப்பிடம் உண்டு. அமைதியான சூழல். 6 மாத முற்பணம்.', []],
        ['phones', 'sell', 'iPhone 13 128GB, like new', 'Used for one year, no scratches, with box and charger. Battery health 91%.', ['condition' => 'used', 'mobile_brand' => 'apple', 'mobile_model' => 'apple_iphone_13']],
    ];

    public function run(ImageProcessor $images, PhotoFiles $files, Places $places): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Sample ads are never seeded in production.');
        }
        // The process environment, not env(): this is a one-off setting of a run, not configuration.
        $folder = (string) getenv('PERF_PHOTOS');
        $photos = $folder === '' ? [] : (glob(rtrim($folder, '/\\').'/*.jpg') ?: []);
        if ($photos === []) {
            throw new RuntimeException('Set PERF_PHOTOS to a folder of JPEG photos (apps/web/perf/RESULTS.md says how they are made).');
        }

        $rules = ImageRules::fromConfig((array) config('media.photos'));
        $clean = array_map(static fn (string $file): CleanImage => $images->process((string) file_get_contents($file), $rules), $photos);
        $seller = User::factory()->create(['display_name' => 'Sample Seller', 'created_at' => now()->subYear()]);
        $towns = [];
        foreach ([['colombo', 'nugegoda'], ['colombo', 'dehiwala'], ['kandy', 'peradeniya'], ['kandy', 'katugastota']] as [$districtSlug, $townSlug]) {
            $district = $places->district($districtSlug) ?? throw new RuntimeException("No district {$districtSlug}");
            $town = $places->cityIn($district->id, $townSlug) ?? throw new RuntimeException("No town {$townSlug}");
            $towns[] = ['province_id' => $district->parentId, 'district_id' => $district->id, 'city_id' => $town->id];
        }

        // Ten of each kind, a minute apart, so results pages are full and paged.
        for ($i = 0; $i < 60; $i++) {
            [$category, $type, $title, $description, $values] = self::ADS[$i % count(self::ADS)];
            $title = $i < count(self::ADS) ? $title : "{$title} ({$i})";
            $ad = Listing::factory()->in($category)->create([
                'user_id' => $seller->id,
                'ad_type' => AdType::from($type),
                'title' => $title,
                'description' => $description,
                'text_script' => Text::script($title)->value,
                'slug' => Str::slug($title) ?: $category,
                'price_minor' => (500_000 + $i * 37_000) * 100,
                'attribute_values' => $values,
                'status' => ListingStatus::Live,
                'published_at' => now()->subMinutes(60 - $i),
                'expires_at' => now()->addDays(60),
                ...$towns[$i % count($towns)],
            ]);
            $this->photos($ad, $clean, $i, $files);
        }
    }

    /**
     * @param  list<CleanImage>  $clean
     */
    private function photos(Listing $ad, array $clean, int $offset, PhotoFiles $files): void
    {
        $first = null;
        for ($position = 0; $position < 3; $position++) {
            $image = $clean[($offset + $position) % count($clean)];
            $media = ListingMedia::query()->create([
                'user_id' => $ad->user_id, 'listing_id' => $ad->id, 'status' => PhotoStatus::Ready,
                'upload_type' => 'image/jpeg', 'upload_bytes' => strlen($image->master), 'position' => $position,
            ]);
            [$master, $screen, $thumb, $medium] = $files->cleanKeys($media);
            $files->disk()->put($master, $image->master);
            $files->disk()->put($screen, $image->screen);
            $files->disk()->put($medium, $image->medium);
            $files->disk()->put($thumb, $image->thumbnail);
            $media->fill([
                'storage_key' => $master, 'screen_key' => $screen, 'medium_key' => $medium, 'thumb_key' => $thumb,
                'width' => $image->width, 'height' => $image->height, 'bytes' => strlen($image->master),
                'phash' => $image->phash, 'processed_at' => now(),
            ])->save();
            $first ??= $media->id;
        }
        $ad->forceFill(['cover_media_id' => $first, 'media_count' => 3])->save();
    }
}
