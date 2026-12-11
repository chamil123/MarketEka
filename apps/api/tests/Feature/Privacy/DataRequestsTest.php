<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\ConsentPurpose;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Messaging\Models\Message;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Search\Models\Favourite;
use App\Modules\Search\Models\RecentlyViewed;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use App\Shared\Privacy\PrepareDataExport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * A member's own data (K-4-18, ACC-07): a copy of everything Marketeka keeps about them, and
 * closing the account, which takes it off the site at once and erases its data 30 days later,
 * keeping only what the rules' record needs.
 */
function privacyCall(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->json($method, "/api/v1{$path}", $body);
}

/** A fresh code to the member's phone: downloading and closing need it (12 §1.3). */
function privacyReverify(string $e164 = '+94771234567'): void
{
    test()->travel(31)->seconds();
    privacyCall('POST', '/me/verify-again')->assertOk();
    privacyCall('POST', '/me/verify-again/confirm', ['code' => lastCodeSentTo($e164)])->assertOk();
}

/**
 * @param  array<string, string>|null  $csv  the spreadsheets beside it, by file name
 * @return array<string, mixed> the JSON inside a downloaded copy
 */
function privacyCopy(TestResponse $download, ?string &$readme = null, ?array &$csv = null): array
{
    $path = tempnam(sys_get_temp_dir(), 'kx-test');
    file_put_contents($path, $download->streamedContent());
    $zip = new ZipArchive;
    $zip->open($path);
    $json = (string) $zip->getFromName('marketeka-data.json');
    $readme = (string) $zip->getFromName('README.txt');
    $csv = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (str_starts_with($name, 'csv/')) {
            $csv[substr($name, 4)] = (string) $zip->getFromIndex($i);
        }
    }
    $zip->close();
    unlink($path);

    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
});

it('lists every module that keeps data about members', function (): void {
    expect(array_map(static fn ($part) => $part->name(), app(DataRequests::class)->parts()))
        ->toBe(['identity', 'listings', 'search', 'messaging', 'trust', 'business', 'billing', 'notifications']);
});

it('prepares a copy in the background, tells the member, and lets them download it after a fresh code', function (): void {
    signInMemberByCode()->assertOk();
    $me = User::query()->sole();
    $me->forceFill(['display_name' => 'Nimal Perera'])->save();
    $ad = chatAd($me, ['title' => 'Toyota Axio 2017', 'price_minor' => 485_000_000]);
    $other = chatAd(User::factory()->withPhone('+94777654321')->create(), ['title' => 'Honda Fit 2014']);
    Favourite::query()->create(['user_id' => $me->id, 'listing_id' => $other->id, 'listing_public_id' => $other->public_id, 'created_at' => now()]);
    RecentlyViewed::query()->create(['user_id' => $me->id, 'listing_id' => $other->id, 'listing_public_id' => $other->public_id, 'viewed_at' => now()]);
    startChat($other, 'Is it still available?')->assertCreated();

    // Asked from the Sinhala website: the note in the copy is in Sinhala.
    $this->withHeaders(fromWebsite(['X-Locale' => 'si']))->postJson('/api/v1/me/data-requests/export')->assertStatus(202)->assertJsonPath('data.type', 'export');
    $list = privacyCall('GET', '/me/data-requests')->assertOk()
        ->assertJsonPath('data.0.ready', true)
        ->assertJsonPath('meta.export_days', 7)
        ->assertJsonPath('meta.erase_days', 30);
    $id = $list->json('data.0.id');
    expect(MemberNotification::query()->where('user_id', $me->id)->sole()->type->value)->toBe('data_export_ready');

    privacyCall('GET', "/me/data-requests/{$id}/download")->assertForbidden()->assertJsonPath('error.code', 'reverification_required');
    privacyReverify();
    $download = privacyCall('GET', "/me/data-requests/{$id}/download")->assertOk()->assertHeader('Content-Type', 'application/zip');
    $copy = privacyCopy($download, $readme, $csv);

    expect($copy['account']['id'])->toBe($me->public_id)
        ->and($copy['account']['name'])->toBe('Nimal Perera')
        ->and($copy['phone_numbers'][0]['number'])->toBe('+94771234567')
        ->and($copy['sign_in'][0])->toMatchArray(['by' => 'phone', 'id' => '+94771234567'])
        ->and(array_column($copy['ads'], 'title'))->toBe(['Toyota Axio 2017'])
        ->and($copy['ads'][0]['price'])->toBe(485_000_000)
        ->and($copy['saved_ads'][0]['ad'])->toBe($other->public_id)
        ->and($copy['recently_viewed'][0]['ad'])->toBe($other->public_id)
        ->and($copy['conversations'][0]['ad'])->toBe($other->public_id)
        ->and($copy['conversations'][0]['you_were'])->toBe('buyer')
        ->and($copy['conversations'][0]['messages'][0]['text'])->toBe('Is it still available?')
        ->and($copy['devices'])->not->toBeEmpty()
        ->and($copy['notice_choices']['quiet_hours'])->toBeTrue()
        ->and($readme)->toContain('මාකටේකා')
        ->and($ad->public_id)->toBe($copy['ads'][0]['id']);

    // The same sections as spreadsheets; a conversation's messages in their own file.
    expect($csv)->toHaveKeys(['account.csv', 'ads.csv', 'saved_ads.csv', 'conversations.csv', 'conversations.messages.csv'])
        ->and($csv['conversations.messages.csv'])->toStartWith("\u{FEFF}conversation_id,from,kind,text,")
        ->and($csv['conversations.messages.csv'])->toContain("{$copy['conversations'][0]['id']},you,text,Is it still available?,")
        ->and($csv['conversations.csv'])->not->toContain('Is it still available?');

    expect(AuditEntry::query()->where('subject_id', $me->id)->where('action', 'like', 'privacy.%')->pluck('action')->all())
        ->toBe(['privacy.export.requested', 'privacy.export.ready', 'privacy.export.downloaded']);
    expect(DataRequest::query()->sole()->downloaded_at)->not->toBeNull();
});

it('prepares one copy at a time, and shows only the member\'s own', function (): void {
    Queue::fake();
    signInMemberByCode()->assertOk();

    privacyCall('POST', '/me/data-requests/export')->assertStatus(202)->assertJsonPath('data.status', 'open')->assertJsonPath('data.ready', false);
    privacyCall('POST', '/me/data-requests/export')->assertStatus(409)->assertJsonPath('error.code', 'data_request_open');
    Queue::assertPushed(PrepareDataExport::class, 1);
    $id = DataRequest::query()->sole()->public_id;

    privacyReverify();
    privacyCall('GET', "/me/data-requests/{$id}/download")->assertStatus(409)->assertJsonPath('error.code', 'export_not_ready');

    actAs('+94777654321');
    privacyCall('GET', '/me/data-requests')->assertOk()->assertJsonCount(0, 'data');
    privacyReverify('+94777654321');
    privacyCall('GET', "/me/data-requests/{$id}/download")->assertNotFound();
});

it('deletes a copy after 7 days', function (): void {
    signInMemberByCode()->assertOk();
    privacyCall('POST', '/me/data-requests/export')->assertStatus(202);
    $copy = DataRequest::query()->sole();
    Storage::disk('local')->assertExists((string) $copy->file_key);

    $this->travel(8)->days();
    Artisan::call('retention:run');
    Storage::disk('local')->assertMissing((string) $copy->file_key);
    expect($copy->refresh()->file_key)->toBeNull();

    privacyReverify();
    privacyCall('GET', "/me/data-requests/{$copy->public_id}/download")->assertStatus(410)->assertJsonPath('error.code', 'export_expired');
    privacyCall('GET', '/me/data-requests')->assertJsonPath('data.0.ready', false);
});

it('is for signed-in members only', function (): void {
    privacyCall('GET', '/me/data-requests')->assertUnauthorized();
    privacyCall('POST', '/me/data-requests/export')->assertUnauthorized();
    privacyCall('DELETE', '/me')->assertUnauthorized();
});

it('closes the account at once: off the site, signed out, alerts and marketing stopped', function (): void {
    signInMemberByCode()->assertOk();
    $me = User::query()->sole();
    $ad = chatAd($me);
    $other = chatAd(User::factory()->withPhone('+94777654321')->create());
    Favourite::query()->create(['user_id' => $me->id, 'listing_id' => $other->id, 'listing_public_id' => $other->public_id, 'created_at' => now()]);
    PushSubscription::query()->create(['user_id' => $me->id, 'device_id' => 'd1', 'endpoint' => 'https://fcm.googleapis.com/x', 'endpoint_hash' => hash('sha256', 'x'), 'p256dh' => 'p', 'auth' => 'a', 'device_label' => 'Chrome']);
    privacyCall('POST', '/me/consents/marketing', ['channel' => 'sms', 'granted' => true])->assertOk();

    privacyCall('DELETE', '/me')->assertForbidden()->assertJsonPath('error.code', 'reverification_required');
    privacyReverify();
    privacyCall('DELETE', '/me')->assertOk()->assertJsonPath('data.erase_on', now()->addDays(30)->toIso8601ZuluString());

    app('auth')->forgetGuards();
    privacyCall('GET', '/me')->assertUnauthorized();
    expect($me->refresh()->status)->toBe(MemberStatus::Deleted)
        ->and(MemberSession::query()->where('user_id', $me->id)->whereNull('revoked_at')->count())->toBe(0)
        ->and(Listing::query()->find($ad->id))->toBeNull()
        ->and(Listing::query()->withTrashed()->find($ad->id)?->title)->toBe('Toyota Axio 2017')
        ->and(Favourite::query()->where('user_id', $me->id)->count())->toBe(0)
        ->and(PushSubscription::query()->where('user_id', $me->id)->count())->toBe(0)
        ->and(Consent::query()->where('user_id', $me->id)->where('purpose', ConsentPurpose::MarketingSms->value)->orderByDesc('id')->first()?->granted)->toBeFalse();
    $this->getJson("/api/v1/ads/{$ad->public_id}")->assertNotFound();

    // The number cannot sign in to it again, nor open another account, until it is erased.
    $this->travel(61)->seconds();
    signInMemberByCode()->assertForbidden()->assertJsonPath('error.code', 'account_closed');
    expect(User::query()->count())->toBe(2);
    expect(AuditEntry::query()->where('action', 'privacy.account.closed')->sole()->subject_id)->toBe((string) $me->id);
});

it('erases the closed account 30 days later, keeping what the rules\' record needs', function (): void {
    signInMemberByCode()->assertOk();
    $me = User::query()->sole();
    $me->forceFill(['display_name' => 'Nimal Perera', 'email' => 'nimal@example.lk', 'email_verified_at' => now()])->save();
    $sold = chatAd($me, ['title' => 'Toyota Axio 2017', 'status' => ListingStatus::Sold, 'contact_phone_ids' => [UserPhone::query()->sole()->id]]);
    $removed = chatAd($me, ['title' => 'Fake iPhone', 'status' => ListingStatus::Removed]);
    $photo = ListingMedia::query()->create([
        'user_id' => $me->id, 'listing_id' => $sold->id, 'status' => PhotoStatus::Ready, 'upload_type' => 'image/jpeg', 'upload_bytes' => 1000,
        'storage_key' => "photos/{$sold->id}.webp", 'thumb_key' => "photos/{$sold->id}-thumb.webp", 'phash' => 'abcd', 'position' => 0,
    ]);
    Storage::disk('media')->put("photos/{$sold->id}.webp", 'x');
    $seller = User::factory()->withPhone('+94777654321')->create();
    startChat(chatAd($seller), 'Hello, is it available?')->assertCreated();
    privacyCall('POST', '/me/consents/marketing', ['channel' => 'whatsapp', 'granted' => true])->assertOk();

    privacyReverify();
    privacyCall('DELETE', '/me')->assertOk();

    $this->travel(29)->days();
    Artisan::call('retention:run');
    expect($me->refresh()->display_name)->toBe('Nimal Perera');

    $this->travel(2)->days();
    Artisan::call('retention:run');
    $me->refresh();
    expect($me->display_name)->toBeNull()
        ->and($me->email)->toBeNull()
        ->and($me->status)->toBe(MemberStatus::Deleted)
        ->and(UserPhone::query()->where('user_id', $me->id)->count())->toBe(0)
        ->and(MemberSession::query()->where('user_id', $me->id)->count())->toBe(0);

    $sold = Listing::query()->withTrashed()->findOrFail($sold->id);
    expect($sold->title)->toBe('')
        ->and($sold->description)->toBe('')
        ->and($sold->contact_phone_ids)->toBe([])
        ->and($sold->price_minor)->not->toBeNull()
        ->and($photo->refresh()->storage_key)->toBeNull()
        ->and($photo->phash)->toBe('abcd');
    Storage::disk('media')->assertMissing("photos/{$sold->id}.webp");
    // Removed under a rule: the evidence of that decision stays its own period.
    expect(Listing::query()->withTrashed()->findOrFail($removed->id)->title)->toBe('Fake iPhone')
        // The other member keeps the conversation.
        ->and(Message::query()->where('sender_id', $me->id)->value('body'))->toBe('Hello, is it available?')
        // The ledger stays as proof: the yes, and the no written when the account closed.
        ->and(Consent::query()->where('user_id', $me->id)->pluck('granted')->all())->toBe([true, false]);

    $request = DataRequest::query()->where('type', 'deletion')->sole();
    expect($request->status->value)->toBe('done')
        ->and($request->summary['identity'])->toBeGreaterThan(0)
        ->and($request->summary['listings'])->toBe(2);
    expect(AuditEntry::query()->where('action', 'privacy.account.erased')->sole()->after['rows'])->toBe($request->summary);

    // The number is free again: it opens a new account.
    signInMemberByCode()->assertOk();
    expect(User::query()->where('status', 'active')->count())->toBe(2);
});

it('keeps a banned account\'s numbers out after its data is erased', function (): void {
    $banned = User::factory()->withPhone('+94771234567')->create(['status' => MemberStatus::Banned]);
    app(DataRequests::class)->close($banned->id, Locale::English, Actor::staff(1), 'Asked by email on 6 December 2026.');
    expect(BlockedNumber::query()->count())->toBe(1)
        ->and(BlockedNumber::query()->value('hash'))->not->toContain('771234567');

    $this->travel(31)->days();
    Artisan::call('retention:run');
    expect(UserPhone::query()->count())->toBe(0);

    signInMemberByCode()->assertForbidden()->assertJsonPath('error.code', 'account_closed');
    expect(User::query()->count())->toBe(1);

    expect(fn () => app(DataRequests::class)->close($banned->id, Locale::English, Actor::staff(1)))
        ->toThrow(ApiException::class);
    $request = DataRequest::query()->sole();
    expect($request->source)->toBe('staff')
        ->and($request->staff_id)->toBe(1)
        ->and(AuditEntry::query()->where('action', 'privacy.account.closed')->sole()->reason)->toBe('Asked by email on 6 December 2026.');

    // Five years on, the number is free.
    $this->travel(5)->years();
    Artisan::call('retention:run');
    expect(BlockedNumber::query()->count())->toBe(0);
});
