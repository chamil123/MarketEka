<?php

declare(strict_types=1);

namespace App\Shared\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Base for every module's service provider. Loads, when present:
 *   Database/Migrations/   the module's migrations
 *   routes/api.php         routes under /api/v1, with the "api" middleware group, named "api.v1.*"
 *   lang/                  translations, namespaced by the module name in lower case
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $directory = $this->moduleDirectory();

        if (is_dir($directory.'/Database/Migrations')) {
            $this->loadMigrationsFrom($directory.'/Database/Migrations');
        }

        if (is_file($directory.'/routes/api.php') && ! $this->app->routesAreCached()) {
            Route::prefix('api/v1')->middleware('api')->name('api.v1.')->group($directory.'/routes/api.php');
        }

        if (is_dir($directory.'/lang')) {
            $this->loadTranslationsFrom($directory.'/lang', strtolower($this->moduleName()));
        }
    }

    protected function moduleName(): string
    {
        return (string) ModuleRegistry::moduleOf(static::class);
    }

    protected function moduleDirectory(): string
    {
        return dirname((string) (new ReflectionClass(static::class))->getFileName());
    }
}
