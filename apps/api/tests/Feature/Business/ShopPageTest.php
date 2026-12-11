<?php

declare(strict_types=1);

use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\TestPhotos;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('media');
    config(['features.business_accounts.default' => true, 'media.disk' => 'media']);
});

/** The signed-in member (+94771234567) with a business staff have verified. */
function shopOwner(string $status = 'verified'): User
{
    signInMemberByCode()->assertOk();
    $owner = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id,
        'owner_user_id' => $owner->id,
        'name' => 'Lanka Motors',
        'slug' => 'lanka-motors',
        'type' => BusinessType::Company,
        'registration_no' => 'PV/'.Str::upper(Str::random(6)),
        'verification_status' => $status,
        'verified_at' => $status === 'verified' ? now() : null,
        'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);

    return $owner;
}

/** @param  array<string, mixed>  $changes */
function saveShop(array $changes = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->putJson('/api/v1/me/business/shop', [
        'about' => "Reconditioned cars since 1998.\nAll vehicles inspected.",
        'hours' => ['mon' => ['opens' => '08:30', 'closes' => '17:30'], 'tue' => ['opens' => '08:30', 'closes' => '17:30'], 'sun' => null],
        'branches' => [['name' => 'Head office', 'district' => 'colombo', 'city' => 'angulana', 'address' => '12 Galle Road']],
        'whatsapp_phone_id' => null,
        ...$changes,
    ]);
}

it('lets the owner of a verified business write its shop page, and shows it to everyone', function (): void {
    $owner = shopOwner();
    $phone = UserPhone::query()->where('user_id', $owner->id)->sole();

    saveShop(['whatsapp_phone_id' => $phone->id])->assertNoContent();

    $account = $this->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertOk();
    $account->assertJsonPath('data.shop.path', "/shop/{$owner->public_id}")
        ->assertJsonPath('data.shop.whatsapp_phone_id', $phone->id)
        ->assertJsonPath('data.shop.phones.0.number', '077 123 4567')
        ->assertJsonPath('data.shop.branches.0.name', 'Head office');

    $shop = $this->getJson("/api/v1/shops/{$owner->public_id}")->assertOk();
    $shop->assertJsonPath('data.name', 'Lanka Motors')
        ->assertJsonPath('data.about', "Reconditioned cars since 1998.\nAll vehicles inspected.")
        ->assertJsonPath('data.about_lang', 'en')
        ->assertJsonPath('data.hours.mon.opens', '08:30')
        ->assertJsonPath('data.hours.sun', null)
        ->assertJsonPath('data.hours.wed', null)
        ->assertJsonPath('data.branches.0.city.slug', 'angulana')
        ->assertJsonPath('data.branches.0.district.name', 'Colombo')
        ->assertJsonPath('data.whatsapp', true)
        ->assertJsonPath('data.logo', null);

    $link = $this->postJson("/api/v1/shops/{$owner->public_id}/whatsapp")->assertOk()->json('data.link');
    expect($link)->toStartWith('https://wa.me/94771234567?text=')
        ->and(rawurldecode((string) $link))->toContain('Lanka Motors')->not->toContain('http://');
});

it('refuses contact details, bad hours and unknown places, and a number that is not the owner\'s', function (): void {
    shopOwner();
    $other = User::factory()->withPhone('+94779999999')->create();

    $refused = saveShop([
        'about' => 'Call 077 123 4567 or see www.lankamotors.lk',
        'hours' => ['mon' => ['opens' => '18:00', 'closes' => '09:00']],
        'branches' => [['name' => 'X', 'district' => 'colombo', 'city' => 'kandy', 'address' => 'info@lankamotors.lk']],
        'whatsapp_phone_id' => UserPhone::query()->where('user_id', $other->id)->value('id'),
    ])->assertUnprocessable();

    expect(array_keys((array) $refused->json('error.fields')))->toEqualCanonicalizing(['about', 'hours.mon', 'branches.0.name', 'branches.0.city', 'branches.0.address', 'whatsapp_phone_id']);
});

it('has no shop page for a business that is not verified, and none while business accounts are off', function (): void {
    $owner = shopOwner('pending');

    saveShop()->assertStatus(409)->assertJsonPath('error.code', 'shop_not_open');
    $this->getJson("/api/v1/shops/{$owner->public_id}")->assertNotFound();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertJsonPath('data.shop', null);

    Business::query()->update(['verification_status' => 'verified', 'verified_at' => now()]);
    saveShop(['hours' => []])->assertNoContent();
    $this->getJson("/api/v1/shops/{$owner->public_id}")->assertOk()->assertJsonPath('data.whatsapp', false)->assertJsonPath('data.hours', null);
    $this->postJson("/api/v1/shops/{$owner->public_id}/whatsapp")->assertNotFound();

    config(['features.business_accounts.default' => false]);
    $this->getJson("/api/v1/shops/{$owner->public_id}")->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('cleans a logo of its metadata, serves it, replaces it and deletes it with the account', function (): void {
    $owner = shopOwner();

    $this->withHeaders(fromWebsite())->post('/api/v1/me/business/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.txt', 'not an image')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
    $this->withHeaders(fromWebsite())->post('/api/v1/me/business/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.jpg', TestPhotos::jpegWithGps(400, 400))], ['Accept' => 'application/json'])
        ->assertStatus(202);

    $business = Business::query()->sole();
    expect($business->logo_key)->toStartWith("logos/{$business->public_id}/")
        ->and(Storage::disk('media')->files('incoming/logos'))->toBe([]);

    $url = (string) $this->getJson("/api/v1/shops/{$owner->public_id}")->json('data.logo.thumb');
    $image = $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))->assertOk()->assertHeader('Content-Type', 'image/webp');
    $bytes = (string) $image->getContent();
    expect(str_contains($bytes, 'Exif'))->toBeFalse()
        ->and(getimagesizefromstring($bytes)[0] ?? 0)->toBe(128);

    $first = $business->logo_key;
    $this->withHeaders(fromWebsite())->post('/api/v1/me/business/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', TestPhotos::png(TestPhotos::image(300, 200)))], ['Accept' => 'application/json'])
        ->assertStatus(202);
    expect(Storage::disk('media')->exists((string) $first))->toBeFalse()
        ->and($business->refresh()->logo_key)->not->toBe($first);

    saveShop()->assertNoContent();
    $export = app(BusinessPersonalData::class)->export($owner->id)['businesses'][0];
    expect($export['about'])->toStartWith('Reconditioned cars')
        ->and($export['branches'][0]['city'])->toBe('Angulana');
    app(BusinessPersonalData::class)->erase($owner->id);
    expect(Storage::disk('media')->allFiles('logos'))->toBe([]);
});
