<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Middleware;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\Navigation;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Props every back-office page receives (resources/js/types/inertia.d.ts):
 *   app    name, current locale and the locales to switch to
 *   urls   addresses the layout needs (the back office's path is configurable)
 *   t      the back office's translations in the current language
 *   staff  the signed-in staff member, or null
 *   nav    the menu, only with the screens this person may open
 *   flash  a one-off message after a redirect
 */
final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'backoffice';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $staff = CurrentStaff::of($request);

        return [
            ...parent::share($request),
            'app' => [
                'name' => (string) config('app.name'),
                'locale' => Locale::current()->value,
                'locales' => array_map(static fn (Locale $l): array => ['code' => $l->value, 'name' => $l->nativeName()], Locale::all()),
            ],
            // The shell's own links, apart from `urls`, which pages use for theirs (a page's props replace shared ones of the same name).
            'shell_urls' => [
                'home' => route('backoffice.home', absolute: false),
                'sign_out' => route('backoffice.sign-out', absolute: false),
                'locale' => route('backoffice.locale', absolute: false),
                // The public website, opened from the top bar.
                'website' => (string) config('messaging.website_url'),
            ],
            't' => static fn (): array => [
                'ui' => (array) trans('backoffice::ui'),
                'audit' => (array) trans('backoffice::audit'),
                'catalogue' => (array) trans('backoffice::catalogue'),
                // The catalogue's own names of its fields, as its validation messages use them.
                'fields' => (array) trans('catalogue::fields'),
                // Names and help of the shared kernel's flags and settings (K-1-23).
                'features' => (array) trans('features'),
                'settings' => (array) trans('settings'),
                // The terms of use and the privacy notice (K-1-13), and Identity's names of their fields.
                'legal' => (array) trans('backoffice::legal'),
                'moderation' => (array) trans('backoffice::moderation'),
                'members' => (array) trans('backoffice::members'),
                'businesses' => (array) trans('backoffice::businesses'),
                'identity_checks' => (array) trans('backoffice::identity_checks'),
                'billing' => (array) trans('backoffice::billing'),
                'privacy' => (array) trans('backoffice::privacy'),
                'legal_requests' => (array) trans('backoffice::legal_requests'),
                'content' => (array) trans('backoffice::content'),
                'health' => (array) trans('backoffice::health'),
                'transparency' => (array) trans('backoffice::transparency'),
                'legal_fields' => (array) trans('identity::legal.fields'),
            ],
            'staff' => $staff === null ? null : [
                'id' => $staff->id,
                'name' => $staff->name,
                'email' => $staff->email,
                'roles' => array_map(static fn ($role): string => $role->value, $staff->roles),
                'permissions' => array_map(static fn ($permission): string => $permission->value, $staff->permissions),
            ],
            'nav' => $staff === null ? [] : Navigation::for($staff),
            'flash' => static fn (): array => ['status' => $request->session()->get('status')],
        ];
    }
}
