<?php

declare(strict_types=1);

use App\Shared\Audit\AuditEntry;
use App\Shared\Features\Features;
use App\Shared\I18n\Locale;
use App\Shared\Settings\Settings;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Feature flags and settings (K-1-23, ADM-09): defaults in configuration, changes stored and
 * audited, read from the cache, and the public ones given to the website.
 */
it('reads flags from their defaults until someone changes them, and records each change with its reason', function (): void {
    $features = app(Features::class);

    expect($features->enabled('posting'))->toBeTrue()
        ->and($features->enabled('ai'))->toBeFalse();

    $features->set('posting', false, 7, 'Flood of scam ads this morning');
    $features->set('posting', false, 7, 'Again'); // no change, nothing recorded

    expect($features->enabled('posting'))->toBeFalse()
        ->and(collect($features->all())->firstWhere('key', 'posting'))->toMatchArray(['enabled' => false, 'default' => true, 'updated_by' => 7]);

    $entry = AuditEntry::query()->where('action', 'platform.flag.updated')->sole();
    expect($entry->subject_id)->toBe('posting')
        ->and($entry->reason)->toBe('Flood of scam ads this morning')
        ->and($entry->before)->toEqual(['enabled' => true])
        ->and($entry->after)->toEqual(['enabled' => false]);

    expect(fn () => $features->enabled('time_travel'))->toThrow(InvalidArgumentException::class);
});

it('closes a route while its flag is off, explaining in the person\'s language', function (): void {
    Route::middleware(['api', 'feature:posting'])->get('/api/v1/test-posting', fn () => ['ok' => true]);

    $this->getJson('/api/v1/test-posting')->assertOk();

    app(Features::class)->set('posting', false, 1, 'Testing the kill switch');

    $this->getJson('/api/v1/test-posting', ['X-Locale' => 'ta'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'feature_off')
        ->assertJsonPath('error.message', 'மார்க்கெட்டேகாவின் இந்தப் பகுதி தற்போது அணைக்கப்பட்டுள்ளது. பின்னர் மீண்டும் முயற்சிக்கவும்.');
});

it('checks settings by their type and keeps a notice in all three languages or none', function (): void {
    $settings = app(Settings::class);
    expect($settings->get('search_max_page'))->toBe(50);

    expect(fn () => $settings->update(['search_max_page' => '0'], 3))->toThrow(ValidationException::class);
    expect(fn () => $settings->update(['site_notice_en' => 'Maintenance tonight', 'site_notice_si' => '', 'site_notice_ta' => ''], 3))
        ->toThrow(ValidationException::class);

    $settings->update([
        'search_max_page' => '80',
        'site_notice_en' => 'Maintenance tonight from 11 pm',
        'site_notice_si' => 'අද රාත්‍රී 11 සිට නඩත්තුව',
        'site_notice_ta' => 'இன்றிரவு 11 மணி முதல் பராமரிப்பு',
    ], 3);

    expect($settings->get('search_max_page'))->toBe(80)
        ->and($settings->text('site_notice', Locale::Sinhala))->toBe('අද රාත්‍රී 11 සිට නඩත්තුව')
        ->and(AuditEntry::query()->where('action', 'platform.setting.updated')->pluck('subject_id')->sort()->values()->all())->toBe(['search_max_page', 'site_notice']);

    // Emptying all three removes the notice.
    $settings->update(['site_notice_en' => '', 'site_notice_si' => '', 'site_notice_ta' => ''], 3);
    expect($settings->get('site_notice'))->toBeNull();
});

it('gives the website the public flags and the notice in its language', function (): void {
    app(Settings::class)->update(['site_notice_en' => 'Scam warning', 'site_notice_si' => 'වංචා අනතුරු ඇඟවීම', 'site_notice_ta' => 'மோசடி எச்சரிக்கை'], 1);
    app(Features::class)->set('chat', false, 1, 'Spam wave in chat right now');

    $this->getJson('/api/v1/meta', ['X-Locale' => 'si'])->assertOk()
        ->assertJsonPath('data.notice', 'වංචා අනතුරු ඇඟවීම')
        ->assertJsonPath('data.features', ['posting' => true, 'chat' => false, 'otp_email' => true, 'google_sign_in' => false, 'ai_suggestions' => false, 'chat_images' => false, 'chat_offers' => false, 'business_accounts' => false, 'identity_verification' => false, 'promo_codes' => false, 'member_checkout' => false, 'bank_transfer' => false, 'reviews' => false]);
});
