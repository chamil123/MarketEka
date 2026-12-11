<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use RuntimeException;

/** The search engine could not be reached, or refused or failed a request. */
final class SearchUnavailable extends RuntimeException {}
