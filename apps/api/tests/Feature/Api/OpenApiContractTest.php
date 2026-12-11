<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

/**
 * The API contract (10 §2): openapi.json is generated from the code and committed. The Next.js site's
 * TypeScript types are generated from that file (apps/web: npm run api:types; npm run check:contract
 * fails when they are stale). This test fails when the code changed but openapi.json was not
 * regenerated, so the two sides can never drift apart silently.
 */
it('matches the committed openapi.json (run `composer openapi` after changing the API)', function (): void {
    $fresh = tempnam(sys_get_temp_dir(), 'openapi');

    Artisan::call('scramble:export', ['--path' => $fresh]);

    $expected = json_decode((string) file_get_contents(base_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);
    $actual = json_decode((string) file_get_contents($fresh), true, flags: JSON_THROW_ON_ERROR);
    unlink($fresh);

    expect($actual)->toBe($expected);
});

it('documents every API v1 route', function (): void {
    $spec = json_decode((string) file_get_contents(base_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);

    $documented = [];
    foreach ($spec['paths'] as $path => $operations) {
        foreach (array_keys($operations) as $method) {
            $documented[] = strtoupper($method).' /api/v1'.$path;
        }
    }

    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' /'.$route->uri()))
        ->values()
        ->all();

    expect($routes)->each->toBeIn($documented);
});

it('describes errors with the ApiError schema', function (): void {
    $spec = json_decode((string) file_get_contents(base_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($spec['components']['schemas'])->toHaveKey('ApiError')
        ->and($spec['components']['schemas']['ApiError']['properties']['error']['required'])->toBe(['code', 'message', 'request_id']);

    foreach ($spec['components']['responses'] ?? [] as $name => $response) {
        expect($response['content']['application/json']['schema']['$ref'] ?? null)
            ->toBe('#/components/schemas/ApiError', "response {$name} does not use ApiError");
    }
});
