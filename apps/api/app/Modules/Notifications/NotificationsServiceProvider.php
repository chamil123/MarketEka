<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Modules\Billing\Events\BoostRefunded;
use App\Modules\Billing\Events\BoostRerun;
use App\Modules\Billing\Events\BusinessPlanBooked;
use App\Modules\Billing\Events\BusinessPlanEnding;
use App\Modules\Billing\Events\CreditsGiven;
use App\Modules\Business\Events\LeadUnanswered;
use App\Modules\Business\Events\TeamChanged;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Identity\Events\IdentityVerificationChanged;
use App\Modules\Listings\Events\ListingEndingSoon;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Messaging\Events\ConversationRead;
use App\Modules\Messaging\Events\MessageSent;
use App\Modules\Notifications\Actions\ChannelNotifier;
use App\Modules\Notifications\Actions\NotificationsPersonalData;
use App\Modules\Notifications\Actions\NotificationsRetention;
use App\Modules\Notifications\Console\PushCleanCommand;
use App\Modules\Notifications\Console\PushKeysCommand;
use App\Modules\Notifications\Listeners\MarkMessageNoticesRead;
use App\Modules\Notifications\Listeners\TellBusinessOfPlan;
use App\Modules\Notifications\Listeners\TellMemberOfBoost;
use App\Modules\Notifications\Listeners\TellMemberOfCredits;
use App\Modules\Notifications\Listeners\TellMemberOfDataExport;
use App\Modules\Notifications\Listeners\TellMemberOfIdentityCheck;
use App\Modules\Notifications\Listeners\TellMemberOfPriceDrop;
use App\Modules\Notifications\Listeners\TellMemberOfSearchAlert;
use App\Modules\Notifications\Listeners\TellMemberOfTrustDecisions;
use App\Modules\Notifications\Listeners\TellMemberOfUnreadMessage;
use App\Modules\Notifications\Listeners\TellMemberOfVerification;
use App\Modules\Notifications\Listeners\TellReporterOfReport;
use App\Modules\Notifications\Listeners\TellSellerOfAdChanges;
use App\Modules\Notifications\Listeners\TellSellerOfReview;
use App\Modules\Notifications\Listeners\TellTeamOfChanges;
use App\Modules\Notifications\Listeners\TellTeamOfWaitingLead;
use App\Modules\Search\Events\SavedAdPriceDropped;
use App\Modules\Search\Events\SavedSearchMatched;
use App\Modules\Trust\Events\AppealDecided;
use App\Modules\Trust\Events\ReportClosed;
use App\Modules\Trust\Events\ReportFiled;
use App\Modules\Trust\Events\ReviewPublished;
use App\Modules\Trust\Events\SanctionChanged;
use App\Shared\Messaging\Notifier;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\Events\DataExportReady;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\RetentionTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/**
 * Channels, the notification centre and the outbound log (10 §12). Implements the shared kernel's
 * Notifier, so other modules send through it without depending on this module; and listens to
 * Listings and Trust to tell members what happened to their ads and their account (K-2-22), and
 * to Messaging to tell them of a message they have not read (K-4-01).
 * Notifications older than 6 months are deleted daily (11 §11), and so are the web push
 * subscriptions of signed-out devices (K-4-13).
 */
final class NotificationsServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        Notifier::class => ChannelNotifier::class,
    ];

    public function register(): void
    {
        // Notices, choices and alert devices in a member's copy, and gone when they close their account (K-4-18).
        $this->app->tag([NotificationsPersonalData::class], PersonalData::TAG);
        $this->app->tag([NotificationsRetention::class], RetentionTask::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen([ListingStatusChanged::class, ListingEndingSoon::class], TellSellerOfAdChanges::class);
        Event::listen([AppealDecided::class, SanctionChanged::class], TellMemberOfTrustDecisions::class);
        Event::listen(MessageSent::class, TellMemberOfUnreadMessage::class);
        Event::listen(ConversationRead::class, MarkMessageNoticesRead::class);
        Event::listen([ReportFiled::class, ReportClosed::class], TellReporterOfReport::class);
        Event::listen(ReviewPublished::class, TellSellerOfReview::class);
        Event::listen(SavedSearchMatched::class, TellMemberOfSearchAlert::class);
        Event::listen(SavedAdPriceDropped::class, TellMemberOfPriceDrop::class);
        Event::listen(DataExportReady::class, TellMemberOfDataExport::class);
        Event::listen(BusinessVerificationChanged::class, TellMemberOfVerification::class);
        Event::listen(IdentityVerificationChanged::class, TellMemberOfIdentityCheck::class);
        Event::listen(TeamChanged::class, TellTeamOfChanges::class);
        Event::listen(LeadUnanswered::class, TellTeamOfWaitingLead::class);
        Event::listen([BusinessPlanBooked::class, BusinessPlanEnding::class], TellBusinessOfPlan::class);
        Event::listen(CreditsGiven::class, TellMemberOfCredits::class);
        Event::listen([BoostRerun::class, BoostRefunded::class], TellMemberOfBoost::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PushKeysCommand::class, PushCleanCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('notifications:push-clean')->dailyAt('03:50');
        });
    }
}
