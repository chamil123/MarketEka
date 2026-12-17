<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Identity\Events\IdentityVerificationChanged;
use App\Modules\Identity\Events\MemberAffiliationChanged;
use App\Modules\Identity\Events\MemberPhoneRemoved;
use App\Modules\Listings\Actions\EloquentAdCards;
use App\Modules\Listings\Actions\EloquentAdContacts;
use App\Modules\Listings\Actions\EloquentAdPlacements;
use App\Modules\Listings\Actions\EloquentBrowsableAds;
use App\Modules\Listings\Actions\EloquentDrafts;
use App\Modules\Listings\Actions\EloquentListingReview;
use App\Modules\Listings\Actions\EloquentListingRisk;
use App\Modules\Listings\Actions\EloquentListingStates;
use App\Modules\Listings\Actions\EloquentSearchableAds;
use App\Modules\Listings\Actions\EloquentSellerAds;
use App\Modules\Listings\Actions\EloquentTeamAds;
use App\Modules\Listings\Actions\ListingsHealth;
use App\Modules\Listings\Actions\ListingsPersonalData;
use App\Modules\Listings\Actions\ListingsRetention;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Actions\Stats\ArrayStatsBuffer;
use App\Modules\Listings\Actions\Stats\BufferedAdStats;
use App\Modules\Listings\Actions\Stats\EloquentAdFigures;
use App\Modules\Listings\Actions\Stats\ListingStatistics;
use App\Modules\Listings\Actions\Stats\RedisStatsBuffer;
use App\Modules\Listings\Actions\Stats\StatsWriter;
use App\Modules\Listings\Actions\StockRows;
use App\Modules\Listings\Console\AddPhotoSizesCommand;
use App\Modules\Listings\Console\ExpireListingsCommand;
use App\Modules\Listings\Console\FlushAdStatsCommand;
use App\Modules\Listings\Console\RecomputeQualityCommand;
use App\Modules\Listings\Console\RemindEndingListingsCommand;
use App\Modules\Listings\Console\SubmitScheduledCommand;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\AdContacts;
use App\Modules\Listings\Contracts\AdFigures;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Listings\Contracts\BrowsableAds;
use App\Modules\Listings\Contracts\BulkDrafts;
use App\Modules\Listings\Contracts\Drafts;
use App\Modules\Listings\Contracts\EndedAds;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingReview;
use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Listings\Contracts\SellerAds;
use App\Modules\Listings\Contracts\TeamAds;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Events\SellerAdsHeld;
use App\Modules\Listings\Listeners\DropRemovedPhone;
use App\Modules\Listings\Listeners\FollowAffiliation;
use App\Modules\Listings\Listeners\ForgetAdPages;
use App\Modules\Listings\Listeners\MarkIdentityChecked;
use App\Modules\Listings\Listeners\MarkVerifiedBusiness;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Health\HealthFigures;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\RetentionTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/**
 * Ads (K-2-01): their table and histories, the status machine, the posting wizard's drafts
 * (K-2-02) and photos (K-2-03), and the scheduled jobs: expiry every 15 minutes, old drafts
 * deleted daily, abandoned photos and their files every hour. The sellers' figures (K-4-16) are
 * counted through a buffer (K-4-17: Valkey in production) written every minute.
 */
final class ListingsServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ListingLifecycle::class => ListingStateMachine::class,
        ListingReview::class => EloquentListingReview::class,
        ListingRisk::class => EloquentListingRisk::class,
        ListingStates::class => EloquentListingStates::class,
        SellerAds::class => EloquentSellerAds::class,
        AdContacts::class => EloquentAdContacts::class,
        SearchableAds::class => EloquentSearchableAds::class,
        BrowsableAds::class => EloquentBrowsableAds::class,
        Drafts::class => EloquentDrafts::class,
        AdCards::class => EloquentAdCards::class,
        AdPlacements::class => EloquentAdPlacements::class,
        TeamAds::class => EloquentTeamAds::class,
        BulkDrafts::class => StockRows::class,
        AdFigures::class => EloquentAdFigures::class,
    ];

    public function register(): void
    {
        // A member's ads in their copy, when they close their account, and at erasure (K-4-18).
        $this->app->tag([ListingsPersonalData::class], PersonalData::TAG);
        $this->app->tag([ListingsRetention::class], RetentionTask::TAG);
        $this->app->tag([ListingsHealth::class], HealthFigures::TAG);
        $this->app->bind(EndedAds::class, ListingsRetention::class);

        $this->app->singleton(AdStats::class, static fn ($app): AdStats => new BufferedAdStats(
            match (config('listings.stats.buffer')) {
                'redis' => new RedisStatsBuffer($app->make('redis')->connection((string) config('listings.stats.redis_connection')), (string) config('listings.stats.key')),
                'array' => new ArrayStatsBuffer,
                default => null,
            },
            $app->make(StatsWriter::class),
            $app->make(Markets::class),
        ));
        // Read once a request for a page of ads.
        $this->app->scoped(ListingStatistics::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireListingsCommand::class, RemindEndingListingsCommand::class, RecomputeQualityCommand::class, FlushAdStatsCommand::class, AddPhotoSizesCommand::class, SubmitScheduledCommand::class]);
        }

        // The website's caches forget an ad's page when the ad changes (K-3-18).
        Event::listen([ListingStatusChanged::class, ListingUpdated::class, ListingDeleted::class, SellerAdsHeld::class, SellerAdsChanged::class], ForgetAdPages::class);
        // A number that left its member's account leaves their ads too (BR5).
        Event::listen(MemberPhoneRemoved::class, DropRemovedPhone::class);
        // A verified business sells as a trader, with its badge on its ads (K-5-01).
        Event::listen(BusinessVerificationChanged::class, MarkVerifiedBusiness::class);
        Event::listen(IdentityVerificationChanged::class, MarkIdentityChecked::class);
        // A business's team members sell as traders, with its badge, while they work for it (K-5-02).
        Event::listen(MemberAffiliationChanged::class, FollowAffiliation::class);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('listings:expire')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('listings:remind')->hourlyAt(5)->withoutOverlapping();
            $schedule->command('model:prune', ['--model' => [ListingMedia::class]])->hourlyAt(50);
            // The sellers' figures waiting in the buffer (K-4-17).
            $schedule->command('listings:stats-flush')->everyMinute()->withoutOverlapping();
            // Drafts their sellers chose to post later (K-5-07).
            $schedule->command('listings:submit-scheduled')->everyMinute()->withoutOverlapping();
        });
    }
}
