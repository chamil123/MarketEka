<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\EloquentConsentLedger;
use App\Modules\Identity\Actions\GoogleSignIn;
use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sign in with Google (ACC-02, K-1-12), for the website. Answers feature_off while the
 * `google_sign_in` flag is off (at launch) or Google's client id and secret are not set.
 */
final class GoogleSignInController
{
    /**
     * Starts signing in with Google: the address of Google's page to send the browser to.
     *
     * Google sends the browser back to the website's `/{lang}/sign-in/google`, in the language
     * of this request, which then calls POST /auth/google with the `code` and `state` it got.
     *
     * @unauthenticated
     *
     * @throws ApiException feature_off, google_failed (not the website: no session)
     */
    public function start(Request $request, GoogleSignIn $google): JsonResponse
    {
        $data = $request->validate([
            // The website's path to go to afterwards, such as /si/post. Checked again by the website.
            'next' => ['nullable', 'string', 'max:512', 'regex:~^/(?![/\\\\])~'],
        ]);

        return response()->json([
            'data' => [
                // Google's sign-in page, for this visitor only and for 10 minutes.
                'url' => $google->start($request, Locale::current(), $data['next'] ?? null),
            ],
        ]);
    }

    /**
     * Finishes signing in with Google, with what Google sent the browser back with.
     *
     * Signs the website in, in its session, with a new session id. A first sign-in creates the
     * account (`new`), with Google's verified email address and no phone yet.
     *
     * @unauthenticated
     *
     * @throws ApiException google_failed (422: refused, expired, or another browser's), google_email_taken (409: the address has an account; sign in with a code to it), account_closed (403), feature_off
     */
    public function finish(Request $request, GoogleSignIn $google, MemberSessions $sessions, EloquentConsentLedger $consents): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:2048'],
            'state' => ['required', 'string', 'max:128'],
        ]);

        ['user' => $user, 'new' => $new, 'next' => $next] = $google->finish($request, $data['code'], $data['state']);
        $sessions->signIn($user, $request, $new);

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load(['primaryPhone', 'profile'])),
                // True when this sign-in created the account.
                'new' => $new,
                // The website's path given when starting, or null.
                'next' => $next,
                // Documents the member must accept before posting or chatting: show them now.
                // Empty when everything in force is accepted.
                'pending_documents' => $consents->pending($user->id),
            ],
        ]);
    }
}
