<?php

declare(strict_types=1);
use App\Shared\Settings\Settings;

it('describes the API without signing in', function (): void {
    $this->getJson('/api/v1/meta', ['Accept-Language' => 'ta'])
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'name', 'api_version', 'locales', 'locale', 'server_time',
            'market' => ['code', 'name', 'currency', 'timezone', 'default_locale'],
            'features' => ['posting', 'chat', 'otp_email', 'google_sign_in', 'ai_suggestions', 'chat_images', 'chat_offers', 'business_accounts', 'identity_verification', 'promo_codes', 'member_checkout', 'bank_transfer', 'reviews'],
            'notice',
            'contact_email',
            'min_app_build',
        ]])
        ->assertJsonPath('data.features', ['posting' => true, 'chat' => true, 'otp_email' => true, 'google_sign_in' => false, 'ai_suggestions' => false, 'chat_images' => false, 'chat_offers' => false, 'business_accounts' => false, 'identity_verification' => false, 'promo_codes' => false, 'member_checkout' => false, 'bank_transfer' => false, 'reviews' => false])
        ->assertJsonPath('data.notice', null)
        ->assertJsonPath('data.contact_email', null)
        ->assertJsonPath('data.min_app_build', 0)
        ->assertJsonPath('data.api_version', 'v1')
        ->assertJsonPath('data.locales', ['en', 'si', 'ta'])
        ->assertJsonPath('data.locale', 'ta');
});

it('tells the apps the oldest build that still works, as staff set it (K-4-24)', function (): void {
    app(Settings::class)->update(['min_app_build' => 42], staffMember()->id);

    $this->getJson('/api/v1/meta')->assertOk()->assertJsonPath('data.min_app_build', 42);
});
