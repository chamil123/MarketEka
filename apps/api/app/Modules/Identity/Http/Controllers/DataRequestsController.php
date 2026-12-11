<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Resources\DataRequestResource;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use App\Shared\Privacy\DataRequestType;
use App\Shared\Retention\Retention;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A member's own data (K-4-18, ACC-07): a copy of it, and closing the account. Downloading the copy
 * and closing the account need a fresh code first (`recently-verified`, 12 §1.3).
 */
final class DataRequestsController
{
    public function __construct(private readonly DataRequests $requests) {}

    /**
     * The member's copies, the newest first, and how long things take.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $copies = DataRequest::query()->where('user_id', self::user($request)->id)->where('type', DataRequestType::Export->value)
            ->orderByDesc('id')->limit(10)->get();

        return DataRequestResource::collection($copies)->additional([
            'meta' => [
                // Days a copy can be downloaded once ready.
                'export_days' => Retention::days('data_copies'),
                // Days after closing before the account's data is erased.
                'erase_days' => Retention::days('closed_accounts'),
            ],
        ]);
    }

    /**
     * Asks for a copy of everything Marketeka keeps about the member. It is prepared in the
     * background; a notice says when it is ready.
     *
     * @throws ApiException data_request_open (409): a copy is already being prepared
     */
    public function export(Request $request): JsonResponse
    {
        $user = self::user($request);
        $copy = $this->requests->export($user->id, Locale::current(), Actor::user($user->id));

        return (new DataRequestResource($copy))->response()->setStatusCode(202);
    }

    /**
     * Downloads a copy: a ZIP with one JSON file and a note. Needs a fresh code first.
     *
     * @throws ApiException not_found, export_not_ready (409), export_expired (410), reverification_required (403)
     */
    public function download(Request $request, string $id, AuditLog $audit): StreamedResponse
    {
        $user = self::user($request);
        $copy = DataRequest::query()->where('public_id', $id)->where('user_id', $user->id)->where('type', DataRequestType::Export->value)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);

        $response = $this->requests->download($copy);
        $audit->record('privacy.export.downloaded', 'user', $user->id, after: ['request' => $copy->public_id], actor: Actor::user($user->id));

        return $response;
    }

    /**
     * Closes the account: its ads leave the site, it is signed out everywhere, and its data is
     * erased after `erase_days`. It cannot be undone. Needs a fresh code first.
     *
     * @throws ApiException account_closing (409), reverification_required (403)
     */
    public function close(Request $request): JsonResponse
    {
        $user = self::user($request);
        $token = $user->currentAccessToken();
        $closing = $this->requests->close($user->id, Locale::current(), Actor::user($user->id));

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->json([
            'data' => [
                // The day the account's data is erased (UTC).
                'erase_on' => $closing->due_at->toIso8601ZuluString(),
            ],
        ]);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
