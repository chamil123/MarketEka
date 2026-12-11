<?php

declare(strict_types=1);

namespace App\Modules\Listings\Console;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Listings\Actions\QualityScore;
use App\Modules\Listings\Models\Listing;
use Illuminate\Console\Command;

/**
 * Works out every ad's quality score again (K-3-08): after the weights in `config/listings.php`
 * change, and once for ads posted before the score existed. Ads keep their status and dates; no
 * event is sent, so run `search:rebuild` afterwards to rank by the new scores.
 */
final class RecomputeQualityCommand extends Command
{
    protected $signature = 'listings:quality';

    protected $description = 'Work out the quality score of every ad again (K-3-08); then run search:rebuild';

    public function handle(AttributeRules $forms): int
    {
        $changed = 0;
        $seen = 0;
        Listing::query()->select(['id', 'category_id', 'attribute_values', 'media_count', 'description', 'price_minor', 'quality_score'])
            ->chunkById(500, function ($ads) use ($forms, &$changed, &$seen): void {
                foreach ($ads as $ad) {
                    $seen++;
                    $score = QualityScore::of($forms->formOf($ad->category_id), (array) $ad->attribute_values, (int) $ad->media_count, (string) $ad->description, $ad->price_minor);
                    if ($score !== $ad->quality_score) {
                        // A plain update: the score is not a change the seller made.
                        Listing::query()->whereKey($ad->id)->update(['quality_score' => $score]);
                        $changed++;
                    }
                }
            });

        $this->components->info("Quality scores: {$changed} of {$seen} ads changed.");
        if ($changed > 0) {
            $this->components->warn('Run php artisan search:rebuild to rank by the new scores.');
        }

        return self::SUCCESS;
    }
}
