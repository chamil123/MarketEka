<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\ExceptionToResponseExtensions\ValidationExceptionToResponseExtension;

/**
 * Documents validation (422) errors with the ApiError schema instead of Laravel's default body.
 */
final class ApiErrorValidationExtension extends ValidationExceptionToResponseExtension
{
    use DocumentsApiErrors;
}
