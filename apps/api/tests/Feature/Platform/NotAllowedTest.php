<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Messaging\Models\Conversation;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * "Not allowed" (security review, 9 Dec 2026): a member reaches only their own ads and
 * conversations, and a staff screen needs its permission. The rules were in place; these tests
 * keep them there. A member's own records answer 404 to anyone else, so ids cannot be probed.
 */
function asMember(string $phone): void
{
    test()->travel(31)->seconds();
    actAs($phone);
}

it('keeps a seller\'s ads to the seller: resume, renew, the ad\'s own page and its appeal', function (): void {
    $seller = User::factory()->withPhone('+94771234567')->create();
    $paused = Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Paused, 'published_at' => now()->subDays(5), 'expires_at' => now()->addDays(20)]);
    $ended = Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Expired, 'published_at' => now()->subDays(70), 'expires_at' => now()->subDays(10)]);
    $removed = Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Removed, 'published_at' => now()->subDays(5), 'expires_at' => now()->addDays(20)]);

    asMember('+94770000001');
    $mine = fn (string $method, string $path, array $body = []) => test()->withHeaders(fromWebsite())->json($method, "/api/v1/me/listings/{$path}", $body);

    $mine('POST', "{$paused->public_id}/resume")->assertNotFound();
    $mine('POST', "{$ended->public_id}/renew")->assertNotFound();
    $mine('GET', $paused->public_id)->assertNotFound();
    $mine('GET', "{$removed->public_id}/appeal")->assertNotFound();
    $mine('POST', "{$removed->public_id}/appeal", ['text' => 'This ad follows the rules, please look again.'])->assertNotFound();

    expect($paused->refresh()->status)->toBe(ListingStatus::Paused)
        ->and($ended->refresh()->status)->toBe(ListingStatus::Expired)
        ->and(DB::table('appeals')->count())->toBe(0);
});

it('keeps a conversation to its two members: marking it read and unblocking', function (): void {
    $seller = User::factory()->withPhone('+94771234567')->create();
    $ad = chatAd($seller);
    asMember('+94770000001');
    $id = (string) startChat($ad, 'Is it still available?')->assertCreated()->json('data.id');
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/block")->assertNoContent();

    asMember('+94770000002');
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertNotFound();
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/conversations/{$id}/block")->assertNotFound();

    expect(DB::table('user_blocks')->count())->toBe(1)
        ->and(Conversation::query()->where('public_id', $id)->exists())->toBeTrue();
});

it('keeps every staff screen and action behind a permission: a staff member with no role gets none', function (): void {
    signInAsStaff(staffMember());
    // Open to every signed-in staff member: their home, their language, signing in and out.
    $open = ['backoffice.home', 'backoffice.locale', 'backoffice.sign-out'];

    $checked = 0;
    $answered = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RoutingRoute $route */
        $name = (string) $route->getName();
        if (! str_starts_with($route->uri(), 'staff') || str_starts_with($name, 'backoffice.sign-in') || in_array($name, $open, true)) {
            continue;
        }
        $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', static fn (array $m): string => match (true) {
            isset($route->wheres[$m[1]]) && str_contains($route->wheres[$m[1]], 'A-Z') => '01M8FZX2RVG0TVW4JPENH73C27',
            isset($route->wheres[$m[1]]) && preg_match('/^[a-z_|]+$/', $route->wheres[$m[1]]) === 1 => explode('|', $route->wheres[$m[1]])[0],
            ($route->wheres[$m[1]] ?? null) === '[a-z_]+' => 'chat',
            default => '1',
        }, $route->uri());
        $method = $route->methods()[0];

        $status = test()->call($method, $uri)->getStatusCode();
        if ($status !== 403) {
            $answered[] = "{$method} {$uri} ({$name}): {$status}";
        }
        $checked++;
    }
    expect($answered)->toBe([])
        ->and($checked)->toBeGreaterThan(80);
});
