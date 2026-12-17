<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The worker of `composer dev` (php artisan dev) takes the server's queues
        // (deploy/compose.yaml, service `queue`): `default`, then the photo reader's (D29).
        // Laravel's own takes `default` only, so suggestions from photos never ran locally.
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue='.implode(',', self::queues()), 'queue');
        }
    }

    /**
     * The queues a worker takes, first come first served.
     *
     * @return list<string>
     */
    public static function queues(): array
    {
        return array_values(array_unique(['default', (string) config('ai.suggestions.queue', 'ai')]));
    }
}
