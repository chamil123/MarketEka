<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Actions\BillingPersonalData;
use App\Modules\Billing\Actions\EloquentBusinessPlans;
use App\Modules\Billing\Actions\EloquentCredits;
use App\Modules\Billing\Actions\EloquentOrders;
use App\Modules\Billing\Actions\EloquentOutages;
use App\Modules\Billing\Actions\EloquentPriceBook;
use App\Modules\Billing\Actions\EloquentPromoCodes;
use App\Modules\Billing\Actions\EloquentRefunds;
use App\Modules\Billing\Actions\LedgerRevenue;
use App\Modules\Billing\Actions\PlanLiveAds;
use App\Modules\Billing\Console\ExpireOrdersCommand;
use App\Modules\Billing\Console\PlanRemindersCommand;
use App\Modules\Billing\Console\ReconcileCommand;
use App\Modules\Billing\Console\RunPromotionsCommand;
use App\Modules\Billing\Console\SyncProductsCommand;
use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\Credits;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\Outages;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Contracts\Refunds;
use App\Modules\Billing\Contracts\RevenueReport;
use App\Modules\Billing\Listeners\GiveLaunchCredits;
use App\Modules\Billing\Listeners\GiveLaunchOffer;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Shared\Limits\PlanAllowance;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/**
 * Billing (R2; K-6-01, K-6-02): products and their effective-dated prices, orders, payments and
 * the append-only ledger, the boosts on ads, business plans with the launch offer (K-6-09), and
 * promo codes and free credits (K-6-10), the payment gateway (PayHere, K-6-03) with the member's
 * checkout (K-6-07), the daily reconciliation (K-6-04), invoices (K-6-05) and refunds with two
 * people (K-6-11). Without a gateway set up, orders that cost nothing still complete.
 */
final class BillingServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PriceBook::class => EloquentPriceBook::class,
        Orders::class => EloquentOrders::class,
        BusinessPlans::class => EloquentBusinessPlans::class,
        PromoCodes::class => EloquentPromoCodes::class,
        Credits::class => EloquentCredits::class,
        Refunds::class => EloquentRefunds::class,
        Outages::class => EloquentOutages::class,
        RevenueReport::class => LedgerRevenue::class,
        // Listings asks it at posting (K-6-09); off until plan limits are switched on (BR2).
        PlanAllowance::class => PlanLiveAds::class,
    ];

    public function register(): void
    {
        $this->app->tag([BillingPersonalData::class], PersonalData::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([SyncProductsCommand::class, RunPromotionsCommand::class, PlanRemindersCommand::class, ExpireOrdersCommand::class, ReconcileCommand::class]);
        }
        // The launch offer for the first verified businesses (D11, K-6-09).
        Event::listen(BusinessVerificationChanged::class, GiveLaunchOffer::class);
        // The launch credits for sellers, when an ad goes live (K-6-10).
        Event::listen(ListingStatusChanged::class, GiveLaunchCredits::class);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('billing:promotions')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('billing:plan-reminders')->hourlyAt(10)->withoutOverlapping();
            $schedule->command('billing:expire-orders')->everyFiveMinutes()->withoutOverlapping();
            // Early in the morning, Sri Lanka time, when few people pay (K-6-04).
            $schedule->command('billing:reconcile')->dailyAt('03:30')->timezone('Asia/Colombo')->withoutOverlapping();
        });
    }
}
