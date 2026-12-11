<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** One signed-in device: its id and its short name ("Chrome · Android"; empty when unknown). */
final readonly class SignedInDevice
{
    public function __construct(
        public string $id,
        public string $label,
    ) {}
}
