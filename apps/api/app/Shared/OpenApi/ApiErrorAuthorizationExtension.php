<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\ExceptionToResponseExtensions\AuthorizationExceptionToResponseExtension;

/**
 * Documents authorisation (403) errors with the ApiError schema instead of Laravel's default body.
 */
final class ApiErrorAuthorizationExtension extends AuthorizationExceptionToResponseExtension
{
    use DocumentsApiErrors;
}
