<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Levels of the place tree (06 §3). Sellers pick a district, then a town.
 */
enum LocationLevel: string
{
    case Province = 'province';
    case District = 'district';
    case City = 'city';
    case Area = 'area';
}
