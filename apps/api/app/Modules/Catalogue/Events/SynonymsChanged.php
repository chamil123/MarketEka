<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * The search synonym dictionary changed (K-3-04): staff saved a group, or `catalogue:import`
 * loaded the pack. Search gives the engine the new dictionary.
 */
final readonly class SynonymsChanged implements ShouldDispatchAfterCommit {}
