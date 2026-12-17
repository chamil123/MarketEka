<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\DevCommands;

/**
 * The local worker of `composer dev` takes the same queues as the server's. Laravel's own takes
 * `default` only, so the photo reader's jobs (D29, queue `ai`) never ran on a developer's PC.
 */
it('has the worker of composer dev take the server\'s queues', function (): void {
    $queues = implode(',', AppServiceProvider::queues());
    $worker = collect(DevCommands::commands())->firstWhere('name', 'queue');

    expect($queues)->toBe('default,ai')
        ->and($worker['command'] ?? null)->toBe("php artisan queue:listen --tries=1 --timeout=0 --queue={$queues}");

    $compose = (string) file_get_contents(base_path('../../deploy/compose.yaml'));
    expect($compose)->toContain("\"--queue={$queues}\"");
});
