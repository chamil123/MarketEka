<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\Type;

/**
 * Replaces the body Scramble documents for an error response with the ApiError schema, which is
 * what App\Shared\Http\ApiErrors actually returns. Used by the ApiError*Extension classes, which
 * take over from Scramble's own exception extensions.
 */
trait DocumentsApiErrors
{
    public function toResponse(Type $type): ?Response
    {
        $response = parent::toResponse($type);

        if (! $response instanceof Response) {
            return null;
        }

        return $response->setContent('application/json', ApiErrorSchema::in($this->components));
    }
}
