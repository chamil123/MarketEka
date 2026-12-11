<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Listings\Actions\Stats\BufferedAdStats;
use App\Modules\Listings\Actions\Stats\RedisStatsBuffer;
use App\Modules\Listings\Actions\Stats\StatsBuffer;
use App\Modules\Listings\Actions\Stats\StatsWriter;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;

/*
 * Every seller's figures (K-4-16, BIZ-04; 09 §5.9): views of an ad's page, numbers shown, WhatsApp
 * opened, chats started and saves, by day in Sri Lanka, shown on My ads; and the buffer they wait
 * in before they are written (K-4-17).
 */

const BROWSER = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'];

function statsAd(User $seller, array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => $seller->id,
        'status' => ListingStatus::Live,
        'contact_phone_ids' => [UserPhone::query()->where('user_id', $seller->id)->value('id')],
        'allow_whatsapp' => true,
        'published_at' => now(),
        'expires_at' => now()->addDays(60),
        ...$state,
    ]);
}

function seen(Listing $ad, array $headers = BROWSER, string $ip = '203.0.113.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(fromWebsite($headers))->postJson("/api/v1/ads/{$ad->public_id}/view");
}

/** @return array<string, int> the ad's row for today in Sri Lanka */
function figuresToday(Listing $ad): array
{
    $row = ListingDailyStat::query()->where('listing_id', $ad->id)->where('date', now('Asia/Colombo')->toDateString())->first();

    return $row === null ? [] : ['views' => $row->views, 'reveals' => $row->reveals, 'whatsapp_clicks' => $row->whatsapp_clicks, 'chats' => $row->chats, 'favourites' => $row->favourites];
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create();
    $this->ad = statsAd($this->seller, ['title' => 'Toyota Axio 2017']);
});

it('counts a view of a live ad once a visitor a day', function (): void {
    seen($this->ad)->assertNoContent();
    seen($this->ad)->assertNoContent();
    seen($this->ad, ip: '203.0.113.8')->assertNoContent();
    expect(figuresToday($this->ad)['views'])->toBe(2);

    // A member counts once, wherever they connect from.
    actAs('+94770000001');
    seen($this->ad)->assertNoContent();
    seen($this->ad, ip: '198.51.100.1')->assertNoContent();
    expect(figuresToday($this->ad)['views'])->toBe(3);

    // The next day in Sri Lanka, again.
    $this->travelTo(now('Asia/Colombo')->addDay()->setTime(9, 0)->utc());
    seen($this->ad)->assertNoContent();
    expect(figuresToday($this->ad)['views'])->toBe(1)
        ->and((int) ListingDailyStat::query()->where('listing_id', $this->ad->id)->sum('views'))->toBe(4);
});

it('does not count the seller, robots, or an ad that is not live', function (): void {
    seen($this->ad, ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->assertNoContent();
    seen($this->ad, ['User-Agent' => ''])->assertNoContent();
    $paused = statsAd($this->seller, ['status' => ListingStatus::Paused]);
    seen($paused)->assertNoContent();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->withHeaders(fromWebsite(BROWSER))->postJson('/api/v1/ads/01M8FZX2RVG0TVW4JPENH73C27/view')->assertNoContent();

    actAs('+94771234567');
    seen($this->ad)->assertNoContent();

    expect(ListingDailyStat::query()->count())->toBe(0);
});

it('takes a website session signed out from another device as a guest\'s, and signs it out here too', function (): void {
    actAs('+94771234567'); // the seller
    seen($this->ad)->assertNoContent();
    expect(figuresToday($this->ad))->toBe([]); // their own view

    // Signed out from another device: on this public route the session is no longer the seller's.
    MemberSession::query()->where('user_id', $this->seller->id)->update(['revoked_at' => now()]);
    app('auth')->forgetGuards();
    seen($this->ad)->assertNoContent();
    expect(figuresToday($this->ad)['views'])->toBe(1);

    app('auth')->forgetGuards();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertUnauthorized();
});

it('counts numbers shown, WhatsApp opened, chats started and saves where they happen', function (): void {
    actAs('+94770000001');
    $this->withHeaders(fromWebsite())->postJson("/api/v1/ads/{$this->ad->public_id}/contact", ['kind' => 'phone'])->assertOk();
    $this->withHeaders(fromWebsite())->postJson("/api/v1/ads/{$this->ad->public_id}/contact", ['kind' => 'phone'])->assertOk();
    $this->withHeaders(fromWebsite())->postJson("/api/v1/ads/{$this->ad->public_id}/contact", ['kind' => 'whatsapp'])->assertOk();
    startChat($this->ad, 'Is it still available?')->assertCreated();
    startChat($this->ad, 'Can I see it on Saturday?')->assertSuccessful();
    $this->withHeaders(fromWebsite())->putJson("/api/v1/me/favourites/{$this->ad->public_id}")->assertNoContent();

    actAs('+94770000002');
    $this->withHeaders(fromWebsite())->putJson("/api/v1/me/favourites/{$this->ad->public_id}")->assertNoContent();
    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/favourites/{$this->ad->public_id}")->assertNoContent();
    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/favourites/{$this->ad->public_id}")->assertNoContent();

    // The same number seen again within a day is not counted again (K-4-03), nor a second message.
    expect(figuresToday($this->ad))->toBe(['views' => 0, 'reveals' => 1, 'whatsapp_clicks' => 1, 'chats' => 1, 'favourites' => 1]);
});

it('shows the seller each ad\'s figures on My ads, with the views of the last 7 days', function (): void {
    $other = statsAd($this->seller, ['title' => 'Honda Fit 2014']);
    $day = static fn (int $ago): string => now('Asia/Colombo')->subDays($ago)->toDateString();
    $id = $this->ad->id;
    app(StatsWriter::class)->write([
        "{$id}:{$day(8)}:views" => 5,
        "{$id}:{$day(2)}:views" => 3,
        "{$id}:{$day(0)}:views" => 2,
        "{$id}:{$day(0)}:reveals" => 4,
        "{$id}:{$day(0)}:chats" => 1,
        "{$id}:{$day(2)}:favourites" => 3,
        "{$id}:{$day(0)}:favourites" => -1,
    ]);

    actAs('+94771234567');
    $mine = collect($this->withHeaders(fromWebsite())->getJson('/api/v1/me/listings')->assertOk()->json('data'))->keyBy('id');

    expect($mine[$this->ad->public_id]['stats'])->toMatchArray(['views' => 10, 'reveals' => 4, 'whatsapp' => 0, 'chats' => 1, 'saves' => 2])
        ->and(array_column($mine[$this->ad->public_id]['stats']['days'], 'views'))->toBe([0, 0, 0, 0, 3, 0, 2])
        ->and($mine[$this->ad->public_id]['stats']['days'][6]['date'])->toBe($day(0))
        ->and($mine[$other->public_id]['stats'])->toMatchArray(['views' => 0, 'saves' => 0])
        ->and($mine[$other->public_id]['stats']['days'])->toHaveCount(7);

    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$this->ad->public_id}")->assertJsonPath('data.stats.views', 10);
});

it('keeps counts in the buffer until the flush writes them, every minute', function (): void {
    config(['listings.stats.buffer' => 'array']);
    app()->forgetInstance(AdStats::class);
    $stats = app(AdStats::class);

    $stats->count($this->ad->id, AdStat::View);
    $stats->count($this->ad->id, AdStat::View);
    $stats->count($this->ad->id, AdStat::Save);
    $stats->count($this->ad->id, AdStat::Save, -1);
    expect(ListingDailyStat::query()->count())->toBe(0);

    Artisan::call('listings:stats-flush');
    expect(figuresToday($this->ad))->toMatchArray(['views' => 2, 'favourites' => 0]);

    // What comes after a flush waits for the next, and adds to the same row.
    $stats->count($this->ad->id, AdStat::View);
    Artisan::call('listings:stats-flush');
    Artisan::call('listings:stats-flush');
    expect(figuresToday($this->ad)['views'])->toBe(3);
});

it('buffers in Valkey or Redis, and loses nothing a stopped flush left', function (): void {
    try {
        $redis = app('redis')->connection();
        $redis->command('ping');
    } catch (Throwable) {
        $this->markTestSkipped('No Valkey or Redis here (production runs with one).');
    }
    $key = 'marketeka:test-ad-stats:'.bin2hex(random_bytes(4));
    $buffer = new RedisStatsBuffer($redis, $key);

    $buffer->add('1:2026-12-06:views', 2);
    $buffer->add('1:2026-12-06:views', 1);
    $buffer->add('2:2026-12-06:chats', 1);
    expect($buffer->drain())->toEqualCanonicalizing(['1:2026-12-06:views' => 3, '2:2026-12-06:chats' => 1])
        ->and($buffer->drain())->toBe([]);

    // A flush that stopped after taking the hash: the next one reads it.
    $buffer->add('1:2026-12-06:views', 4);
    $redis->command('rename', [$key, $key.':flushing:stopped']);
    expect($buffer->drain())->toBe(['1:2026-12-06:views' => 4]);
});

it('writes only well-formed counts, saves less removals', function (): void {
    $day = now('Asia/Colombo')->toDateString();
    $written = app(StatsWriter::class)->write([
        "{$this->ad->id}:{$day}:views" => 3,
        "{$this->ad->id}:{$day}:favourites" => -1,
        "{$this->ad->id}:{$day}:password" => 9,
        "x:{$day}:views" => 1,
        "{$this->ad->id}:yesterday:views" => 1,
        "{$this->ad->id}:{$day}:chats" => 0,
    ]);

    expect($written)->toBe(1)
        ->and(figuresToday($this->ad))->toMatchArray(['views' => 3, 'favourites' => -1, 'chats' => 0]);
});

it('never fails what a member does when counting fails', function (): void {
    $buffer = new class implements StatsBuffer
    {
        public function add(string $key, int $by): void
        {
            throw new RuntimeException('Valkey is down');
        }

        public function drain(): array
        {
            return [];
        }
    };
    app()->instance(AdStats::class, new BufferedAdStats($buffer, app(StatsWriter::class), app(Markets::class)));

    seen($this->ad)->assertNoContent();
    actAs('+94770000001');
    $this->withHeaders(fromWebsite())->putJson("/api/v1/me/favourites/{$this->ad->public_id}")->assertNoContent();
});

it('counts the reports of pages shown against a limit', function (): void {
    config(['limits.limits.ad_views' => [['max' => 2, 'per' => 3_600, 'by' => 'ip']]]);
    seen($this->ad)->assertNoContent();
    seen($this->ad)->assertNoContent();
    seen($this->ad)->assertStatus(429);
});
