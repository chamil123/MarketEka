<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\InfoObject;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;

/**
 * Makes the exported OpenAPI description (openapi.json) the same on every machine, so the contract
 * test can compare it byte for byte: a fixed title, a relative server URL instead of APP_URL, and the
 * two ways to authenticate.
 */
final class ConfigureOpenApi
{
    public static function register(): void
    {
        Scramble::configure()->withDocumentTransformers(static function (OpenApi $openApi): void {
            $openApi->setInfo(
                InfoObject::make('Marketeka API')
                    ->setVersion((string) config('scramble.info.version'))
                    ->setDescription((string) config('scramble.info.description')),
            );

            $openApi->servers = [Server::make('/api/v1')->setDescription('On the API host, e.g. https://api.marketeka.com/api/v1')];

            $openApi->secure(
                SecurityScheme::apiKey('cookie', (string) config('session.cookie'))
                    ->as('session')
                    ->setDescription('Website: Sanctum cookie session. First GET /sanctum/csrf-cookie, then send the X-XSRF-TOKEN header on writes.'),
            );
            $openApi->secure(
                SecurityScheme::http('bearer')
                    ->as('token')
                    ->setDescription('Mobile apps (R3): Sanctum personal access token.'),
            );

            // Any call can fail (server error, rate limit, maintenance), and every failure has the
            // ApiError body, so each operation gets it as its "default" response. Clients then
            // always have a typed error.
            foreach ($openApi->paths as $path) {
                foreach ($path->operations as $operation) {
                    $operation->addResponse(
                        Response::make('default')
                            ->setDescription('Any other failure, in the ApiError format')
                            ->setContent('application/json', ApiErrorSchema::in($openApi->components)),
                    );
                }
            }
        });
    }
}
