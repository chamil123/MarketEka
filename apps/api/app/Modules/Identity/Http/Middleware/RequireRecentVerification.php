<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Actions\MemberSessions;
use App\Shared\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For sensitive changes (12 §1.3: the phone number, deleting the account): the member must have
 * confirmed it is them with a fresh code on this device in the last few minutes
 * (config/members.php reverify_minutes). Otherwise 403 reverification_required, and the website
 * asks for a code (POST /api/v1/me/verify-again). Use after auth:sanctum: `recently-verified`.
 */
final class RequireRecentVerification
{
    public function __construct(private readonly MemberSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->sessions->recentlyReverified($this->sessions->current($request))) {
            throw new ApiException('reverification_required', 'identity::errors.reverification_required', 403);
        }

        return $next($request);
    }
}
