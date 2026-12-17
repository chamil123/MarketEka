<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\ManageTeam;
use App\Modules\Business\Contracts\TeamRole;
use App\Modules\Business\Http\Resources\TeamResource;
use App\Modules\Business\Http\Resources\TeamView;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A business's team (K-5-02, BIZ-03; 08 §10): the owner, managers and agents. Its owner invites
 * people by their Sri Lankan mobile number, gives them a role, and removes them; a member sees the
 * team and may leave it. Only while the `business_accounts` flag is on.
 */
final class TeamController
{
    public function __construct(
        private readonly ManageTeam $team,
        private readonly TeamView $view,
    ) {}

    /**
     * The member's team: everyone in it with their role and a masked number, and, for the owner,
     * the invitations waiting.
     *
     * @throws ApiException no_team (404): the member owns no business and works for none
     */
    public function show(Request $request): TeamResource
    {
        return $this->current(self::member($request));
    }

    /**
     * Invites someone by their number, as a manager or an agent. The answer is the same whether
     * or not the number has an account. A member who holds the number, verified, is told in the
     * notification centre and by email or on their devices (never by SMS); a number without an
     * account is sent nothing. Whoever signs in with that number verified may accept, until the
     * invitation expires (`invitation_days`). 201, with the team.
     *
     * @throws ValidationException phone, role
     * @throws ApiException not_business_owner (403), business_not_verified (409), already_in_team (409), already_invited (409), team_full (409)
     * @throws TooManyAttempts team_invite
     */
    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            // A Sri Lankan mobile number, as people write it: 077 123 4567, +94 77 123 4567.
            'phone' => ['required', 'string', 'max:40'],
            'role' => ['required', Rule::in(TeamRole::invitableValues())],
        ]);
        $phone = PhoneNumber::parse((string) $data['phone']) ?? throw ValidationException::withMessages(['phone' => __('business::errors.team_phone')]);
        $this->team->invite(self::member($request), $phone, TeamRole::from((string) $data['role']));

        return $this->current(self::member($request))->response()->setStatusCode(201);
    }

    /**
     * Cancels an invitation that waits for an answer. 204.
     *
     * @throws ApiException not_business_owner (403), not_found (404), invitation_closed (409)
     */
    public function cancel(Request $request, string $id): Response
    {
        $this->team->cancel(self::member($request), $id);

        return response()->noContent();
    }

    /**
     * Gives a member of the team another role: manager or agent. The owner keeps theirs.
     *
     * @throws ValidationException role
     * @throws ApiException not_business_owner (403), not_found (404), owner_stays (409)
     */
    public function update(Request $request, string $member): TeamResource
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(TeamRole::invitableValues())],
        ]);
        $this->team->changeRole(self::member($request), $member, TeamRole::from((string) $data['role']));

        return $this->current(self::member($request));
    }

    /**
     * Removes a member from the team: they keep their ads, which stop showing the business's
     * badge. They are told. 204.
     *
     * @throws ApiException not_business_owner (403), not_found (404), owner_stays (409)
     */
    public function remove(Request $request, string $member): Response
    {
        $this->team->remove(self::member($request), $member);

        return response()->noContent();
    }

    /**
     * Leaves the team the member works for: they keep their ads, which stop showing the
     * business's badge. The owner is told. The owner cannot leave their own business. 204.
     *
     * @throws ApiException no_team (404), owner_stays (409)
     */
    public function leave(Request $request): Response
    {
        $this->team->leave(self::member($request));

        return response()->noContent();
    }

    /** @throws ApiException no_team (404) */
    private function current(int $memberId): TeamResource
    {
        $team = $this->view->of($memberId, Locale::current()) ?? throw new ApiException('no_team', 'business::errors.no_team', 404);

        return new TeamResource($team);
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
