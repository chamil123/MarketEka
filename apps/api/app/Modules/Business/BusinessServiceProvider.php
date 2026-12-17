<?php

declare(strict_types=1);

namespace App\Modules\Business;

use App\Modules\Business\Actions\BusinessHealth;
use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Actions\BusinessRetention;
use App\Modules\Business\Actions\EloquentBusinesses;
use App\Modules\Business\Actions\EloquentTeamAccess;
use App\Modules\Business\Actions\LeadInbox;
use App\Modules\Business\Console\LeadAlertsCommand;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Business\Contracts\Leads;
use App\Modules\Business\Listeners\RecordLeads;
use App\Modules\Business\Listeners\RecordVerificationOutcome;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Messaging\Events\ContactRevealed;
use App\Modules\Messaging\Events\MessageSent;
use App\Shared\Health\HealthFigures;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\RetentionTask;
use App\Shared\Teams\TeamAccess;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/**
 * Business accounts (R2, Phase 5): a member's business and its verification (K-5-01), its team
 * (K-5-02), its shop page (K-5-03) and its lead inbox (K-5-04); the dealer tools follow (K-5-05 to
 * K-5-08).
 *
 * It answers Messaging's TeamAccess (who in a team answers a business's buyers) and keeps the lead
 * inbox from Messaging's events. Every 5 minutes it tells teams of buyers waiting too long.
 */
final class BusinessServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        Businesses::class => EloquentBusinesses::class,
        TeamAccess::class => EloquentTeamAccess::class,
        Leads::class => LeadInbox::class,
    ];

    public function register(): void
    {
        $this->app->tag([BusinessPersonalData::class], PersonalData::TAG);
        $this->app->tag([BusinessRetention::class], RetentionTask::TAG);
        $this->app->tag([BusinessHealth::class], HealthFigures::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(BusinessVerificationChanged::class, RecordVerificationOutcome::class);
        Event::listen([MessageSent::class, ContactRevealed::class], RecordLeads::class);

        if ($this->app->runningInConsole()) {
            $this->commands([LeadAlertsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('business:lead-alerts')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
