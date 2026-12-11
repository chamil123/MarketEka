<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * The ApiError component: the body App\Shared\Http\ApiErrors returns for every failure.
 */
final class ApiErrorSchema
{
    public const string NAME = 'ApiError';

    /**
     * A schema that refers to the ApiError component, adding the component on first use.
     */
    public static function in(Components $components): Schema
    {
        if (! $components->hasSchema(self::NAME)) {
            $components->addSchema(self::NAME, Schema::fromType(self::body()));
        }

        /** @var Reference $reference */
        $reference = $components->getSchemaReference(self::NAME);

        return Schema::fromType($reference);
    }

    private static function body(): ObjectType
    {
        $error = (new ObjectType)
            ->addProperty('code', (new StringType)->setDescription('Stable, machine-readable error code, e.g. "not_found", "validation_failed".'))
            ->addProperty('message', (new StringType)->setDescription("Message for people, in the request's language (en, si or ta)."))
            ->addProperty('request_id', (new StringType)->setDescription('Also sent as the X-Request-Id header; quote it when reporting a problem.'))
            ->addProperty('fields', (new ObjectType)
                ->setDescription('Validation errors: messages per field.')
                ->additionalProperties((new ArrayType)->setItems(new StringType)))
            ->addProperty('retry_after', (new IntegerType)->setDescription('Seconds to wait; only for too_many_requests.'))
            ->setRequired(['code', 'message', 'request_id']);

        return (new ObjectType)->addProperty('error', $error)->setRequired(['error']);
    }
}
