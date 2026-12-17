<?php

declare(strict_types=1);

namespace App\Modules\Trust;

use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Trust\Actions\EloquentAppeals;
use App\Modules\Trust\Actions\EloquentDecisionChecks;
use App\Modules\Trust\Actions\EloquentLegalRequests;
use App\Modules\Trust\Actions\EloquentReportDesk;
use App\Modules\Trust\Actions\EloquentRiskSignals;
use App\Modules\Trust\Actions\EloquentSanctions;
use App\Modules\Trust\Actions\EloquentSellerRatings;
use App\Modules\Trust\Actions\ModerationDesk;
use App\Modules\Trust\Actions\ReviewModerationDesk;
use App\Modules\Trust\Actions\RuleBasedSellerRisk;
use App\Modules\Trust\Actions\TrustHealth;
use App\Modules\Trust\Actions\TrustHolds;
use App\Modules\Trust\Actions\TrustPersonalData;
use App\Modules\Trust\Actions\TrustRetention;
use App\Modules\Trust\Actions\TrustTransparency;
use App\Modules\Trust\Console\EndSanctionsCommand;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\DecisionChecks;
use App\Modules\Trust\Contracts\LegalRequests;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\ReportDesk;
use App\Modules\Trust\Contracts\ReviewModeration;
use App\Modules\Trust\Contracts\RiskSignals;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Contracts\SellerRisk;
use App\Modules\Trust\Contracts\TransparencyFigures;
use App\Modules\Trust\Listeners\AssessSubmittedAd;
use App\Modules\Trust\Listeners\CloseMootReviews;
use App\Shared\Health\HealthFigures;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\HoldsRecords;
use App\Shared\Retention\RetentionTask;
use App\Shared\Reviews\SellerRatings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/**
 * Trust: the risk rules at posting (K-2-17), which read every ad sent for review and sort the
 * moderation queues; staff decisions with their record, appeals and second looks (K-2-19); a
 * seller's risk score from plain rules, for staff to read (K-7-10).
 * Sanctions on accounts with strikes (K-2-21), whose suspensions end every 15 minutes when due.
 * Members' reports on a conversation (K-4-07) or an ad, and their queue for staff (K-4-08).
 * Requests from authorities, with their takedowns, copies of data and legal holds (K-4-20). Its
 * records' periods are TrustRetention, and what it holds past them TrustHolds (K-4-19).
 */
final class TrustServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        RiskSignals::class => EloquentRiskSignals::class,
        Moderation::class => ModerationDesk::class,
        Appeals::class => EloquentAppeals::class,
        DecisionChecks::class => EloquentDecisionChecks::class,
        Sanctions::class => EloquentSanctions::class,
        EloquentSanctions::class => EloquentSanctions::class,
        ReportDesk::class => EloquentReportDesk::class,
        LegalRequests::class => EloquentLegalRequests::class,
        ReviewModeration::class => ReviewModerationDesk::class,
        TransparencyFigures::class => TrustTransparency::class,
        SellerRisk::class => RuleBasedSellerRisk::class,
        SellerRatings::class => EloquentSellerRatings::class,
    ];

    public function register(): void
    {
        // Reports, appeals and account measures in a member's copy (K-4-18).
        $this->app->tag([TrustPersonalData::class], PersonalData::TAG);
        $this->app->tag([TrustRetention::class], RetentionTask::TAG);
        $this->app->tag([TrustHealth::class], HealthFigures::TAG);
        $this->app->tag([TrustHolds::class], HoldsRecords::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([EndSanctionsCommand::class]);
        }

        Event::listen(ListingStatusChanged::class, AssessSubmittedAd::class);
        Event::listen([ListingStatusChanged::class, ListingDeleted::class], CloseMootReviews::class);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('trust:end-sanctions')->everyFifteenMinutes()->withoutOverlapping();
        });
    }
}
