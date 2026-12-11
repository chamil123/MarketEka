<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Analytics\AnalyticsHealth;
use App\Shared\Analytics\AnalyticsRetention;
use App\Shared\Audit\AuditLog;
use App\Shared\Audit\MaintainAuditPartitionsCommand;
use App\Shared\Backup\BackupHealth;
use App\Shared\Backup\BackupKeyCommand;
use App\Shared\Backup\DrillBackupCommand;
use App\Shared\Backup\RunBackupCommand;
use App\Shared\Features\Features;
use App\Shared\Features\RequireFeature;
use App\Shared\Health\HealthFigures;
use App\Shared\Limits\Limits;
use App\Shared\Modules\ModuleRegistry;
use App\Shared\Monitoring\HealthProbe;
use App\Shared\Monitoring\MonitorCheckCommand;
use App\Shared\OpenApi\ConfigureOpenApi;
use App\Shared\Privacy\DataRequests;
use App\Shared\Privacy\PrivacyRetention;
use App\Shared\Retention\RetentionTask;
use App\Shared\Retention\RunRetentionCommand;
use App\Shared\Security\BotCheck;
use App\Shared\Security\NoBotCheck;
use App\Shared\Security\TurnstileBotCheck;
use App\Shared\Settings\Settings;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Boots the shared kernel and registers every module listed in config/modules.php.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLog::class);
        $this->app->singleton(Features::class);
        $this->app->singleton(Settings::class);
        $this->app->singleton(DataRequests::class);
        $this->app->tag([PrivacyRetention::class, AnalyticsRetention::class], RetentionTask::TAG);
        $this->app->tag([AnalyticsHealth::class, BackupHealth::class], HealthFigures::TAG);
        // Turnstile, unless turned off for local work; production always checks.
        $this->app->singleton(BotCheck::class, fn (): BotCheck => config('security.bot_check') === 'none' && ! $this->app->isProduction()
            ? new NoBotCheck
            : new TurnstileBotCheck);

        foreach (ModuleRegistry::names() as $module) {
            $this->app->register(ModuleRegistry::providerFor($module));
        }
    }

    public function boot(): void
    {
        // App\Modules\Listings\Models\Listing -> App\Modules\Listings\Database\Factories\ListingFactory;
        // other models keep Laravel's convention (Database\Factories\...).
        Factory::guessFactoryNamesUsing(static function (string $model): string {
            $module = ModuleRegistry::moduleOf($model);

            if ($module !== null) {
                return ModuleRegistry::NAMESPACE.$module.'\\Database\\Factories\\'.class_basename($model).'Factory';
            }

            return 'Database\\Factories\\'.str_replace('App\\Models\\', '', $model).'Factory';
        });

        // ...and back: App\Modules\Listings\Database\Factories\ListingFactory -> App\Modules\Listings\Models\Listing.
        Factory::guessModelNamesUsing(static function (Factory $factory): string {
            $class = $factory::class;
            $module = ModuleRegistry::moduleOf($class);
            $base = substr(class_basename($class), 0, -strlen('Factory'));

            return $module !== null
                ? ModuleRegistry::NAMESPACE.$module.'\\Models\\'.$base
                : 'App\\Models\\'.$base;
        });

        ConfigureOpenApi::register();
        Limits::register();
        $this->app['router']->aliasMiddleware('feature', RequireFeature::class);
        // /up answers 500 when the database or the cache does not answer (K-1-05).
        Event::listen(DiagnosingHealth::class, HealthProbe::class);

        if ($this->app->runningInConsole()) {
            $this->commands([MaintainAuditPartitionsCommand::class, RunRetentionCommand::class, RunBackupCommand::class, DrillBackupCommand::class, BackupKeyCommand::class, MonitorCheckCommand::class]);
        }
    }
}
