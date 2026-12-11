<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\ExceptionToResponseExtensions\NotFoundExceptionToResponseExtension;

/**
 * Documents not-found (404) errors with the ApiError schema instead of Laravel's default body.
 */
final class ApiErrorNotFoundExtension extends NotFoundExceptionToResponseExtension
{
    use DocumentsApiErrors;
}
