<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * What a seller must have verified to post in a category (07 §6 `required_verification`).
 */
enum VerificationLevel: string
{
    case None = 'none';
    case Phone = 'phone';
    case Id = 'id';
    case Business = 'business';
}
