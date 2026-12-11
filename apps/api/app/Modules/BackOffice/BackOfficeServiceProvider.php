<?php

declare(strict_types=1);

namespace App\Modules\BackOffice;

use App\Modules\BackOffice\Http\Middleware\HandleInertiaRequests;
use App\Modules\BackOffice\Http\Middleware\StaffSecurityHeaders;
use App\Modules\BackOffice\Http\Middleware\UseStaffLocale;
use App\Shared\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * The back office (10 §14): Laravel + Inertia + React, on its own subdomain in production
 * (config/staff.php), with the staff sign-in of the Identity module.
 *
 * Routes are in routes/staff.php, under the `staff` middleware group (Identity), named
 * `backoffice.*`. Pages are React components in resources/js/pages.
 */
final class BackOfficeServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        if ($this->app->routesAreCached()) {
            return;
        }

        $route = Route::middleware(['staff', StaffSecurityHeaders::class, UseStaffLocale::class, HandleInertiaRequests::class])
            ->prefix((string) config('staff.path', 'staff'))
            ->name('backoffice.');

        $domain = config('staff.domain');
        if (is_string($domain) && $domain !== '') {
            $route->domain($domain);
        }

        $route->group($this->moduleDirectory().'/routes/staff.php');
    }
}
