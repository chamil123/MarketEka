<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use RuntimeException;

/** The gateway's API did not answer, or not as expected (K-6-04, K-6-11): nothing was changed. */
final class GatewayUnavailable extends RuntimeException {}
