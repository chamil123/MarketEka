<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\Audit\AuditEntry;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The back-office shell and its kit (K-1-17, 10 §14): layout props, menu by permission, language,
 * error pages, and a list screen built on the data table, form and confirm dialog.
 */
it('gives every page the app, the signed-in staff member, the menu and the translations', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Moderator, StaffRole::Support));

    $this->get('/staff')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('Home')
        ->where('app.locale', 'en')
        ->where('app.locales.1', ['code' => 'si', 'name' => 'සිංහල'])
        ->where('shell_urls', ['home' => '/staff', 'sign_out' => '/staff/sign-out', 'locale' => '/staff/locale', 'website' => 'http://localhost:3000'])
        ->where('staff.name', $staff->name)
        ->where('staff.roles', ['moderator', 'support'])
        ->where('staff.permissions', fn ($permissions) => in_array('ads.moderate', $permissions->all(), true) && ! in_array('audit.view', $permissions->all(), true))
        ->where('t.ui.nav.home', 'Home')
        ->where('t.audit.actions.staff.signed_in', 'Signed in'));
});

it('shows each person only the screens they may open', function (StaffRole $role, array $items): void {
    signInAsStaff(staffMember($role));

    $this->get('/staff')->assertInertia(fn (Page $page) => $page->where('nav', fn ($nav) => collect($nav)->flatMap(fn ($group) => collect($group['items'])->pluck('key'))->all() === $items));
})->with([
    [StaffRole::Moderator, ['home', 'moderation_queue', 'moderation_appeals', 'moderation_checks', 'moderation_reports', 'moderation_reviews', 'members', 'businesses', 'identity_checks']],
    // Support may see ads (ads.view) but not decide on them, nor read reports (K-4-08: they show private messages).
    [StaffRole::Support, ['home', 'moderation_queue', 'moderation_appeals', 'moderation_checks', 'members', 'orders', 'refunds', 'outages']],
    [StaffRole::ContentManager, ['home', 'categories', 'attributes', 'places', 'synonyms', 'legal', 'pages', 'safety_notices', 'rule_texts', 'canned_replies']],
    [StaffRole::Administrator, ['home', 'health', 'transparency', 'moderation_queue', 'moderation_appeals', 'moderation_checks', 'moderation_reports', 'moderation_reviews', 'members', 'businesses', 'identity_checks', 'orders', 'refunds', 'outages', 'revenue', 'prices', 'promos', 'categories', 'attributes', 'places', 'synonyms', 'legal', 'pages', 'safety_notices', 'rule_texts', 'canned_replies', 'accounts', 'settings']],
    [StaffRole::SuperAdministrator, ['home', 'health', 'transparency', 'moderation_queue', 'moderation_appeals', 'moderation_checks', 'moderation_reports', 'moderation_reviews', 'members', 'businesses', 'identity_checks', 'data_requests', 'legal_requests', 'orders', 'refunds', 'outages', 'revenue', 'prices', 'promos', 'categories', 'attributes', 'places', 'synonyms', 'legal', 'pages', 'safety_notices', 'rule_texts', 'canned_replies', 'accounts', 'settings', 'flags', 'audit', 'retention']],
]);

it('refuses a screen without its permission, on the server, with a page in the person\'s language', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Moderator));
    $staff->update(['locale' => 'si']);

    $this->get('/staff/accounts')->assertForbidden()->assertInertia(fn (Page $page) => $page
        ->component('Error')
        ->where('status', 403)
        ->where('t.ui.errors.403', 'මෙම පිටුව විවෘත කිරීමට ඔබට අවසර නැත.'));

    $this->post('/staff/accounts/1/suspend', ['reason' => 'No permission for this'])->assertForbidden();
});

it('switches language, remembered on the account', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Support));

    $this->from('/staff')->post('/staff/locale', ['locale' => 'ta'])->assertRedirect('/staff');

    expect($staff->fresh()?->locale->value)->toBe('ta');
    $this->get('/staff')
        ->assertSee('<html lang="ta">', false)
        ->assertHeader('Content-Language', 'ta')
        ->assertInertia(fn (Page $page) => $page->where('app.locale', 'ta')->where('t.ui.nav.home', 'முகப்பு'));

    $this->post('/staff/locale', ['locale' => 'fr'])->assertSessionHasNoErrors(); // errors go to the staff session...
    expect($staff->fresh()?->locale->value)->toBe('ta'); // ...and nothing changes
});

it('lets someone signed out choose the sign-in page\'s language', function (): void {
    $this->from('/staff/sign-in')->post('/staff/locale', ['locale' => 'si'])->assertRedirect('/staff/sign-in');

    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page->where('app.locale', 'si')->where('t.ui.sign_in.title', 'කාර්ය මණ්ඩල පුරනය'));
});

it('lists staff accounts with search, filters, sorting and pages', function (): void {
    $me = signInAsStaff(staffMember(StaffRole::Administrator));
    $me->update(['name' => 'Admin Person', 'email' => 'admin@marketeka.com']);
    StaffUser::factory()->role(StaffRole::Moderator)->create(['name' => 'Nimal Perera', 'email' => 'nimal@marketeka.com']);
    StaffUser::factory()->suspended()->role(StaffRole::Support)->create(['name' => 'Sunil Fernando', 'email' => 'sunil@marketeka.com']);
    StaffUser::factory()->count(30)->role(StaffRole::Moderator)->create();

    $this->get('/staff/accounts')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('accounts/Index')
        ->where('accounts.total', 33)
        ->where('accounts.per_page', 25)
        ->where('accounts.last_page', 2)
        ->has('accounts.rows', 25)
        ->where('query.sort', 'name'));

    $this->get('/staff/accounts?search=nimal')->assertInertia(fn (Page $page) => $page
        ->where('accounts.total', 1)
        ->where('accounts.rows.0.email', 'nimal@marketeka.com')
        ->where('accounts.rows.0.roles', ['moderator'])
        ->where('accounts.rows.0.totp', false)
        ->where('accounts.rows.0.can_suspend', true));

    $this->get('/staff/accounts?filter[status]=suspended')->assertInertia(fn (Page $page) => $page
        ->where('accounts.total', 1)
        ->where('accounts.rows.0.name', 'Sunil Fernando')
        ->where('accounts.rows.0.can_suspend', false));

    $this->get('/staff/accounts?filter[role]=administrator')->assertInertia(fn (Page $page) => $page
        ->where('accounts.total', 1)
        ->where('accounts.rows.0.can_suspend', false)); // not oneself

    $this->get('/staff/accounts?sort=email&direction=desc&per_page=50')->assertInertia(fn (Page $page) => $page
        ->where('accounts.rows', fn ($rows) => ($emails = collect($rows)->pluck('email')->all()) === collect($emails)->sortDesc()->values()->all())
        ->has('accounts.rows', 33)
        ->where('query.per_page', 50));

    // Not a sortable column, not a filter, not a page size: ignored. A page past the end shows the last.
    $this->get('/staff/accounts?sort=password&filter[password]=x&per_page=7&page=99')->assertInertia(fn (Page $page) => $page
        ->where('query.sort', 'name')
        ->where('query.filters', [])
        ->where('query.per_page', 25)
        ->where('accounts.page', 2)
        ->has('accounts.rows', 8));
});

it('matches search text literally, wildcards included', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    StaffUser::factory()->create(['name' => 'Has 100% in the name']);

    $this->get('/staff/accounts?search=%25')->assertInertia(fn (Page $page) => $page->where('accounts.total', 1));
    $this->get('/staff/accounts?search=_')->assertInertia(fn (Page $page) => $page->where('accounts.total', 0));
});

it('suspends an account through the confirm dialog, only with a reason', function (): void {
    $me = signInAsStaff(staffMember(StaffRole::Administrator));
    $moderator = staffMember(StaffRole::Moderator);

    $this->from('/staff/accounts')->post("/staff/accounts/{$moderator->id}/suspend", ['reason' => 'short'])->assertRedirect('/staff/accounts');
    $this->get('/staff/accounts')->assertInertia(fn (Page $page) => $page->where('errors.reason', 'The reason field must be at least 10 characters.'));
    expect($moderator->fresh()?->status->value)->toBe('active');

    $this->from('/staff/accounts')->post("/staff/accounts/{$moderator->id}/suspend", ['reason' => 'Left the company on Friday'])->assertRedirect('/staff/accounts');
    $this->get('/staff/accounts')->assertInertia(fn (Page $page) => $page->where('flash.status', ['tone' => 'success', 'message' => 'The account is suspended.']));

    expect($moderator->fresh()?->status->value)->toBe('suspended')
        ->and(AuditEntry::query()->where('action', 'staff.account.suspended')->sole()->actor_id)->toBe($me->id);
});

it('sends someone back with a message when the page had expired (419)', function (): void {
    // Tests skip the CSRF check, so a route stands in for it, inside the back office's middleware.
    Route::middleware(['staff'])->prefix('staff')->name('backoffice.')
        ->post('expired-for-test', fn () => throw new TokenMismatchException)->name('expired-for-test');
    app('router')->getRoutes()->refreshNameLookups();

    $this->from('/staff/sign-in')->post('/staff/expired-for-test')->assertRedirect('/staff/sign-in');

    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page
        ->where('flash.status', ['tone' => 'error', 'message' => 'The page had expired. Please try again.']));
});

it('has no edit controls for anything a seller wrote (BR6): back-office routes only read, approve, return, remove or suspend', function (): void {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'backoffice.'));

    expect($routes->filter(fn ($route) => array_intersect($route->methods(), ['PUT', 'PATCH', 'DELETE']) !== [])->map->uri()->values()->all())->toBe([]);
});
