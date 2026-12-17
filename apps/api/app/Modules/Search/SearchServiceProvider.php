<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Catalogue\Events\SynonymsChanged;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Events\SellerAdsHeld;
use App\Modules\Search\Actions\EngineListingSearch;
use App\Modules\Search\Actions\IndexHealth;
use App\Modules\Search\Actions\SearchHealth;
use App\Modules\Search\Actions\SearchPersonalData;
use App\Modules\Search\Actions\SearchRetention;
use App\Modules\Search\Actions\SimilarAds;
use App\Modules\Search\Console\RebuildSearchIndexCommand;
use App\Modules\Search\Console\SearchAlertsCommand;
use App\Modules\Search\Console\SearchStatusCommand;
use App\Modules\Search\Console\SyncSearchIndexCommand;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchIndex;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\DatabaseSearch;
use App\Modules\Search\Engine\FallbackEngine;
use App\Modules\Search\Engine\MeilisearchEngine;
use App\Modules\Search\Engine\NullEngine;
use App\Modules\Search\Engine\SearchEngine;
use App\Modules\Search\Listeners\PushSynonyms;
use App\Modules\Search\Listeners\QueueIndexChanges;
use App\Modules\Search\Listeners\TellSaversOfPriceDrop;
use App\Shared\Health\HealthFigures;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\RetentionTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/**
 * Search (K-3): the engine behind one interface (Meilisearch, config/search.php), the index of
 * live ads and its rebuild, the indexer that follows Listings' events, the romanised key for
 * Sinhala and Tamil, and the synonym dictionary (Catalogue's, K-3-04) given to the engine when it
 * changes. `search:sync` runs every minute (waiting changes, the lag alert). Suggestions as the
 * buyer types come from the catalogue and from daily counts of searched words (K-3-09).
 * Favourites, saved searches and alerts come with later items.
 */
final class SearchServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ListingSearch::class => EngineListingSearch::class,
        SearchIndex::class => IndexHealth::class,
    ];

    public function register(): void
    {
        // Saved ads, saved searches and recently viewed in a member's copy, and gone when they close their account (K-4-18).
        $this->app->tag([SearchPersonalData::class], PersonalData::TAG);
        $this->app->tag([SearchRetention::class], RetentionTask::TAG);
        $this->app->tag([SearchHealth::class], HealthFigures::TAG);

        $this->app->singleton(SearchEngine::class, static fn (): SearchEngine => match (config('search.engine')) {
            'meilisearch' => new MeilisearchEngine(
                (string) config('search.meilisearch.host'),
                is_string(config('search.meilisearch.key')) ? config('search.meilisearch.key') : null,
                (int) config('search.meilisearch.timeout'),
                (int) config('search.meilisearch.task_timeout'),
                (float) config('search.meilisearch.connect_timeout', 0.5),
            ),
            'array' => new ArrayEngine,
            default => new NullEngine,
        });

        // The searches buyers wait on fall back to the database when the engine cannot answer
        // (K-3-13). The sitemap's counts do not: a wrong count there would mislead crawlers.
        $this->app->when([EngineListingSearch::class, SimilarAds::class])->needs(SearchEngine::class)
            ->give(static fn ($app): SearchEngine => new FallbackEngine($app->make(SearchEngine::class), $app->make(DatabaseSearch::class)));
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([RebuildSearchIndexCommand::class, SyncSearchIndexCommand::class, SearchStatusCommand::class, SearchAlertsCommand::class]);
        }

        Event::listen([ListingStatusChanged::class, ListingUpdated::class, ListingDeleted::class, SellerAdsHeld::class, SellerAdsChanged::class], QueueIndexChanges::class);
        Event::listen(SynonymsChanged::class, PushSynonyms::class);
        // A lower price on a saved ad (K-5-16).
        Event::listen(ListingUpdated::class, TellSaversOfPriceDrop::class);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('search:sync')->everyMinute()->withoutOverlapping();
            // Saved searches' digests (K-4-12): each morning in Sri Lanka (07:00 there, 01:30 UTC) [A].
            $schedule->command('search:alerts')->dailyAt((string) config('search.saved.alert_at'))->withoutOverlapping();
        });
    }
}
