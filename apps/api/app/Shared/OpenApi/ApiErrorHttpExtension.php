<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\ExceptionToResponseExtensions\HttpExceptionToResponseExtension;

/**
 * Documents HTTP errors with the ApiError schema instead of Laravel's default body.
 */
final class ApiErrorHttpExtension extends HttpExceptionToResponseExtension
{
    use DocumentsApiErrors;
}
