<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;

/**
 * The Next.js site signs in with Sanctum cookie sessions; the apps (R3) with tokens (10 §11).
 * Sign-in itself (one-time codes) arrives with K-1-11; these tests cover the session plumbing.
 */
const SITE = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'];

it('hands the website a CSRF cookie', function (): void {
    $this->withHeaders(SITE)->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN');
});

it('returns the signed-in member, by public id', function (): void {
    $user = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Nimali']);

    $this->actingAs($user)->withHeaders(SITE)->getJson('/api/v1/me')
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $user->public_id, 'display_name' => 'Nimali', 'phone' => '077 123 4567', 'email' => null,
            'locale' => 'en', 'kind' => 'private', 'member_since' => $user->created_at?->toIso8601ZuluString(), 'district' => null,
        ]]);
});

it('signs the website out by ending the session', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withHeaders(SITE)->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->assertGuest('web');
});

it('signs an app out by revoking only the token in use', function (): void {
    $user = User::factory()->create();
    $inUse = $user->createToken('phone')->plainTextToken;
    $user->createToken('tablet');

    $this->withToken($inUse)->postJson('/api/v1/auth/logout')->assertNoContent();

    expect($user->tokens()->pluck('name')->all())->toBe(['tablet']);
});
