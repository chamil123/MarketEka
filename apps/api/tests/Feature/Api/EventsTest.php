<?php

declare(strict_types=1);

use App\Shared\Analytics\ActivityEvent;
use App\Shared\Analytics\AnalyticsHealth;
use App\Shared\Analytics\AnalyticsRetention;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Product analytics (K-4-25; 08 §14): the website and the apps send events; only those
 * config/analytics.php allows are kept, with only the properties it allows, and nothing about the
 * sender. First-party only. Kept 13 months, then only daily counts.
 */

/** A batch as the website's beacon sends it: text/plain from the website's address, with no CSRF token. */
function beacon(array $events, ?string $anon = 'k3f9c2a8b7d6e5f4a3b2c1d0', string $platform = 'web'): TestResponse
{
    $body = json_encode(['platform' => $platform, 'anon' => $anon, 'events' => $events], JSON_THROW_ON_ERROR);

    return test()->call('POST', '/api/v1/events', [], [], [], ['CONTENT_TYPE' => 'text/plain;charset=UTF-8', 'HTTP_ORIGIN' => 'http://localhost:3000', 'HTTP_ACCEPT' => '*/*'], $body);
}

it('keeps the events and properties it allows, and drops the rest without a word', function (): void {
    $at = CarbonImmutable::now('UTC')->subMinutes(2);

    beacon([
        ['name' => 'search.click', 'at' => $at->getTimestampMs(), 'props' => ['position' => 3, 'page' => 1]],
        ['name' => 'posting.step', 'props' => ['step' => 'photos', 'category' => 'vehicles.cars', 'phone' => '0771234567']],
        ['name' => 'web_vital', 'props' => ['metric' => 'LCP', 'value' => 2140.5, 'page' => 'ad', 'network' => '4g']],
        // Not allowed: an unknown event, a value of the wrong kind, words where a key goes.
        ['name' => 'page.view', 'props' => ['url' => '/en/ad/x']],
        ['name' => 'search.click', 'props' => ['position' => 'third']],
        ['name' => 'chat.warning_shown', 'props' => ['warning' => 'Send me 5000 to 077 123 4567']],
        'not an event',
    ])->assertStatus(202)->assertExactJson(['data' => ['accepted' => 3, 'rejected' => 4]]);

    $events = ActivityEvent::query()->orderBy('id')->get();
    expect($events->pluck('name')->all())->toBe(['search.click', 'posting.step', 'web_vital'])
        ->and($events[0]->occurred_at->getTimestamp())->toBe($at->getTimestamp())
        ->and($events[0]->value)->toEqual('3.000')
        ->and($events[1]->props)->toBe(['step' => 'photos', 'category' => 'vehicles.cars'])
        ->and($events[2]->value)->toEqual('2140.500')
        ->and($events->pluck('anon_id')->unique()->all())->toBe(['k3f9c2a8b7d6e5f4a3b2c1d0'])
        ->and($events->pluck('platform')->unique()->all())->toBe(['web']);
});

it('keeps nothing about the sender: no account, and no id that is not a random one', function (): void {
    signInMemberByCode()->assertOk();

    beacon([['name' => 'search.click', 'props' => ['position' => 1, 'page' => 1]]], anon: '077-123-4567')->assertStatus(202);
    $this->withHeaders(fromWebsite())->postJson('/api/v1/events', ['events' => [['name' => 'search.click', 'props' => ['position' => 2, 'page' => 1]]], 'platform' => 'tv'])->assertStatus(202);

    expect(ActivityEvent::query()->pluck('user_id')->unique()->all())->toBe([null])
        ->and(ActivityEvent::query()->pluck('anon_id')->unique()->all())->toBe([null])
        ->and(ActivityEvent::query()->pluck('platform')->unique()->all())->toBe(['web']);
    // A stated time more than a day away is replaced by when the event came.
    beacon([['name' => 'search.click', 'at' => 1_000_000_000_000, 'props' => ['position' => 1, 'page' => 1]]]);
    expect(ActivityEvent::query()->latest('id')->first()?->occurred_at->isToday())->toBeTrue();
});

it('takes at most 20 events a request and a body of at most 32 KB', function (): void {
    beacon(array_fill(0, 25, ['name' => 'search.click', 'props' => ['position' => 1, 'page' => 1]]))->assertExactJson(['data' => ['accepted' => 20, 'rejected' => 5]]);
    beacon([['name' => 'search.click', 'props' => ['position' => 1, 'page' => 1, 'padding' => str_repeat('x', 40_000)]]])->assertExactJson(['data' => ['accepted' => 0, 'rejected' => 0]]);
});

it('takes a limited number of requests from one address', function (): void {
    config(['limits.limits.events' => [['max' => 2, 'per' => 60, 'by' => 'ip']]]);
    beacon([])->assertStatus(202);
    beacon([])->assertStatus(202);
    beacon([])->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});

it('keeps raw events 13 months, then only how many there were each day', function (): void {
    $old = CarbonImmutable::now('UTC')->subMonths(14)->setTime(10, 0);
    foreach ([[$old, 'search.click'], [$old, 'search.click'], [$old->addDay(), 'web_vital'], [CarbonImmutable::now('UTC'), 'search.click']] as [$at, $name]) {
        DB::table('activity_events')->insert(['name' => $name, 'occurred_at' => $at, 'received_at' => $at, 'platform' => 'web', 'props' => '{}']);
    }
    $rule = (new AnalyticsRetention)->rules()['activity_events'];

    expect($rule())->toBe(3)
        ->and(ActivityEvent::query()->count())->toBe(1)
        ->and(DB::table('activity_daily')->orderBy('day')->get(['day', 'name', 'events'])->map(fn ($row) => [(string) $row->day, $row->name, (int) $row->events])->all())
        ->toBe([[$old->toDateString(), 'search.click', 2], [$old->addDay()->toDateString(), 'web_vital', 1]]);

    // A day that comes back (a late batch) is added to, not counted again.
    DB::table('activity_events')->insert(['name' => 'search.click', 'occurred_at' => $old, 'received_at' => $old, 'platform' => 'web', 'props' => '{}']);
    expect($rule())->toBe(1)
        ->and((int) DB::table('activity_daily')->where('name', 'search.click')->value('events'))->toBe(3);
});

it('gives the health dashboard the vitals of real visits and how many finish what they start', function (): void {
    $now = CarbonImmutable::now('UTC');
    $event = function (string $name, string $anon, array $props = [], ?float $value = null) use ($now): void {
        DB::table('activity_events')->insert(['name' => $name, 'occurred_at' => $now->subHour(), 'received_at' => $now, 'platform' => 'web', 'anon_id' => $anon, 'value' => $value, 'props' => json_encode($props)]);
    };
    foreach ([1200, 1800, 2600, 4000] as $i => $lcp) {
        $event('web_vital', "tab{$i}aaaaaaaaaaaaaa", ['metric' => 'LCP'], $lcp);
    }
    $event('web_vital', 'tab0aaaaaaaaaaaaaa', ['metric' => 'CLS'], 0.05);
    // Two tabs start posting, one sends; three see results, one opens an ad.
    $event('posting.step', 'tabAaaaaaaaaaaaaaa', ['step' => 'category']);
    $event('posting.step', 'tabBaaaaaaaaaaaaaa', ['step' => 'category']);
    $event('posting.step', 'tabBaaaaaaaaaaaaaa', ['step' => 'photos']);
    $event('posting.submitted', 'tabAaaaaaaaaaaaaaa');
    foreach (['tabC', 'tabD', 'tabE'] as $tab) {
        $event('search.results', "{$tab}aaaaaaaaaaaaaa", ['results' => 12]);
    }
    $event('search.click', 'tabDaaaaaaaaaaaaaa', ['position' => 2], 2);

    $figures = app(AnalyticsHealth::class)->over($now->subDay(), $now);

    expect($figures['vitals.lcp_p75'])->toEqual(2600)
        ->and($figures['vitals.cls_p75'])->toEqual(0.05)
        ->and($figures['vitals.inp_p75'])->toBeNull()
        ->and($figures['posting.completion_share'])->toEqual(0.5)
        ->and($figures['search.click_share'])->toEqual(0.3333)
        ->and($figures['chat.warning_report_share'])->toBeNull();
});
