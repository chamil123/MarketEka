<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Features\Features;
use App\Shared\Settings\Settings;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The flags and settings screens (K-1-23, ADM-09): flags for super administrators, settings for
 * administrators (08 §10); every change audited, a flag only with a reason.
 */
it('opens settings to administrators and flags to super administrators only', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/settings')->assertOk()->assertInertia(fn (Page $page) => $page->component('platform/Settings'));
    $this->get('/staff/flags')->assertForbidden();
    $this->post('/staff/flags/posting', ['enabled' => false, 'reason' => 'Should not be allowed'])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $this->get('/staff/flags')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('platform/Flags')
        ->where('flags.0.key', 'posting')
        ->where('flags.0.enabled', true)
        ->where('flags.0.url', '/staff/flags/posting')
        ->where('t.features.posting.label', 'New ads'));
});

it('switches a flag with a reason, and shows who changed it', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $staff->update(['name' => 'Kamala Silva']);

    $this->from('/staff/flags')->post('/staff/flags/otp_sms', ['enabled' => false, 'reason' => 'short']);
    $this->get('/staff/flags')->assertInertia(fn (Page $page) => $page->has('errors.reason'));
    expect(app(Features::class)->enabled('otp_sms'))->toBeTrue();

    $this->post('/staff/flags/otp_sms', ['enabled' => false, 'reason' => 'SMS pumping from one network'])->assertRedirect('/staff/flags');

    expect(app(Features::class)->enabled('otp_sms'))->toBeFalse();
    $this->get('/staff/flags')->assertInertia(fn (Page $page) => $page
        ->where('flash.status.message', 'The switch is changed.')
        ->where('flags', fn ($flags) => collect($flags)->firstWhere('key', 'otp_sms')['changed_by'] === 'Kamala Silva'));

    $this->post('/staff/flags/no_such_flag', ['enabled' => true, 'reason' => 'Does not exist at all'])->assertNotFound();
});

it('saves settings, with errors under the right field', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));

    $this->get('/staff/settings')->assertInertia(fn (Page $page) => $page
        ->where('values.search_max_page', 50)
        ->where('values.site_notice_en', '')
        ->where('settings.0.key', 'site_notice'));

    $this->from('/staff/settings')->post('/staff/settings', ['search_max_page' => '5000', 'site_notice_en' => 'Only English', 'site_notice_si' => '', 'site_notice_ta' => '']);
    $this->get('/staff/settings')->assertInertia(fn (Page $page) => $page
        ->has('errors.search_max_page')
        ->where('errors.site_notice_si', fn (string $message) => str_contains($message, 'Site notice (සිංහල)')));

    $this->post('/staff/settings', ['search_max_page' => '75', 'otp_alert_per_hour' => '500', 'site_notice_en' => '', 'site_notice_si' => '', 'site_notice_ta' => ''])
        ->assertRedirect('/staff/settings');
    expect(app(Settings::class)->get('search_max_page'))->toBe(75);
});

it('lists how long each kind of record is kept, and what the last nightly run removed (K-4-19)', function (): void {
    // Who reads the audit log (audit.view) [A].
    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $this->get('/staff/retention')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('platform/Retention')
        ->where('last_run', null)
        ->has('rules', count(config('retention.periods')))
        ->where('rules.0', ['key' => 'otp_challenges', 'label' => 'Sign-in codes, from when they were sent', 'period' => '30 days', 'last_count' => null]));

    $this->artisan('retention:run')->assertSuccessful();
    $this->from('/staff/retention')->post('/staff/locale', ['locale' => 'si']);
    $this->get('/staff/retention')->assertInertia(fn (Page $page) => $page
        ->where('last_run.failed', [])
        ->where('rules.0.last_count', 0)
        ->where('rules.3.period', 'වසර 5'));

    // Every rule has its words in every language.
    foreach (['en', 'si', 'ta'] as $locale) {
        foreach (array_keys(config('retention.periods')) as $key) {
            expect(trans("backoffice::retention.rules.{$key}", [], $locale))->not->toStartWith('backoffice::');
        }
    }

    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/retention')->assertForbidden();
});
