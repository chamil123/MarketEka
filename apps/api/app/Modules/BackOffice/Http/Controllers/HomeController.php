<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * The back office's first page: who is signed in and with which roles (shared props). The
 * administrator dashboard (09 §5.11, ADM-08) replaces its body when its backlog item arrives.
 */
final class HomeController
{
    public function __invoke(): Response
    {
        return Inertia::render('Home');
    }
}
