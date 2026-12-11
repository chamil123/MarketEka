<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * The numbers of a live ad, for showing them (K-4-03). Never part of the ad page itself.
 */
interface AdContacts
{
    /** The ad's contact when it is live; null otherwise (in review, sold, ended, removed, unknown). */
    public function of(string $publicId): ?AdContact;
}
