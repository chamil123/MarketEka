<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Actions\EloquentAffiliations;
use App\Modules\Identity\Actions\EloquentConsentLedger;
use App\Modules\Identity\Actions\EloquentLegalDocuments;
use App\Modules\Identity\Actions\EloquentMemberDirectory;
use App\Modules\Identity\Actions\EloquentMembers;
use App\Modules\Identity\Actions\EloquentMemberStanding;
use App\Modules\Identity\Actions\EloquentSignedInDevices;
use App\Modules\Identity\Actions\EloquentStaffAccounts;
use App\Modules\Identity\Actions\EloquentTrustFacts;
use App\Modules\Identity\Actions\EloquentVerifications;
use App\Modules\Identity\Actions\IdentityHealth;
use App\Modules\Identity\Actions\IdentityPersonalData;
use App\Modules\Identity\Actions\IdentityRetention;
use App\Modules\Identity\Actions\TotpStaffSignIn;
use App\Modules\Identity\Auth\ScopedSessionManager;
use App\Modules\Identity\Auth\StaffSession;
use App\Modules\Identity\Console\CreateStaffCommand;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\ConsentLedger;
use App\Modules\Identity\Contracts\LegalDocuments;
use App\Modules\Identity\Contracts\MemberDirectory;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\MemberStanding;
use App\Modules\Identity\Contracts\SignedInDevices;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\StaffSignIn;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Contracts\Verifications;
use App\Modules\Identity\Http\Middleware\KeepStaffSessionValid;
use App\Modules\Identity\Http\Middleware\OptionalMemberSession;
use App\Modules\Identity\Http\Middleware\PreventStaffRequestForgery;
use App\Modules\Identity\Http\Middleware\RequireRecentVerification;
use App\Modules\Identity\Http\Middleware\RestrictStaffIps;
use App\Modules\Identity\Http\Middleware\StartStaffSession;
use App\Modules\Identity\Http\Middleware\TrackMemberSession;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\Health\HealthFigures;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\RetentionTask;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Members (phone sign-in arrives with K-1-11) and staff accounts.
 *
 * For the back office it provides:
 *   - the `staff` guard (config/auth.php) on its own session store (Auth\StaffSession);
 *   - the `staff` middleware group, which the back office's routes use: IP allow-list, staff
 *     session, CSRF with the staff cookie, and the idle and suspension check;
 *   - one Gate ability per StaffPermission, so routes say `can:audit.view`.
 */
final class IdentityServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        StaffAccounts::class => EloquentStaffAccounts::class,
        StaffSignIn::class => TotpStaffSignIn::class,
        ConsentLedger::class => EloquentConsentLedger::class,
        LegalDocuments::class => EloquentLegalDocuments::class,
        Members::class => EloquentMembers::class,
        MemberStanding::class => EloquentMemberStanding::class,
        MemberDirectory::class => EloquentMemberDirectory::class,
        TrustFacts::class => EloquentTrustFacts::class,
        SignedInDevices::class => EloquentSignedInDevices::class,
        Verifications::class => EloquentVerifications::class,
        Affiliations::class => EloquentAffiliations::class,
    ];

    public function register(): void
    {
        $this->app->singleton(StaffSession::STORE, static fn (Application $app) => StaffSession::make($app));

        // Laravel's session manager, able to switch to the staff store for a back-office request.
        $this->app->singleton('session', static fn (Application $app) => new ScopedSessionManager($app));

        // The account's part of a member's copy, closing and erasure (K-4-18).
        $this->app->tag([IdentityPersonalData::class], PersonalData::TAG);
        $this->app->tag([IdentityRetention::class], RetentionTask::TAG);
        $this->app->tag([IdentityHealth::class], HealthFigures::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Auth::extend('staff-session', static function (Application $app, string $name, array $config): SessionGuard {
            $guard = new SessionGuard(
                $name,
                $app['auth']->createUserProvider($config['provider'] ?? null),
                $app->make(StaffSession::STORE),
                rehashOnLogin: false, // the password is checked by StaffSignIn, which rehashes
                hashKey: $app['config']->get('app.key'),
            );
            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));

            return $guard;
        });

        // An app's token ends after as long without use as a website session (12 §1.3: 30 days
        // idle; security review, 9 Dec 2026). Before, only the 90-day clean-up removed it.
        Sanctum::authenticateAccessTokensUsing(static function (PersonalAccessToken $token, bool $valid): bool {
            $lastUse = $token->last_used_at ?? $token->created_at;

            return $valid && $lastUse !== null && $lastUse->greaterThan(now()->subMinutes((int) config('session.lifetime')));
        });

        foreach (StaffPermission::cases() as $permission) {
            Gate::define($permission->value, static fn (mixed $user): bool => $user instanceof StaffUser && $user->isActive() && $user->hasPermission($permission));
        }

        /** @var Router $router */
        $router = $this->app['router'];
        $router->middlewareGroup('staff', [
            RestrictStaffIps::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartStaffSession::class,
            ShareErrorsFromSession::class,
            PreventStaffRequestForgery::class,
            KeepStaffSessionValid::class,
            SubstituteBindings::class,
        ]);

        // Members' devices (K-1-14): every signed-in route, and the re-verification gate.
        $router->aliasMiddleware('member-session', TrackMemberSession::class);
        $router->aliasMiddleware('member-session-optional', OptionalMemberSession::class);
        $router->aliasMiddleware('recently-verified', RequireRecentVerification::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateStaffCommand::class]);
        }
    }
}
