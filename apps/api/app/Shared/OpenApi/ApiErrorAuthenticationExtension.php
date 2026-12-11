<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\ExceptionToResponseExtensions\AuthenticationExceptionToResponseExtension;

/**
 * Documents authentication (401) errors with the ApiError schema instead of Laravel's default body.
 */
final class ApiErrorAuthenticationExtension extends AuthenticationExceptionToResponseExtension
{
    use DocumentsApiErrors;
}
