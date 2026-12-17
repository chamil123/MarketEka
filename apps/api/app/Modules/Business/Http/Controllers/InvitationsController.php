<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\AnswerInvitations;
use App\Modules\Business\Http\Resources\InvitationsResource;
use App\Modules\Business\Http\Resources\TeamResource;
use App\Modules\Business\Http\Resources\TeamView;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Invitations to businesses' teams (K-5-02) waiting for the member: sent to one of their verified
 * numbers, not expired. They accept (joining the team, with the business's badge on their ads)
 * or decline. Only while the `business_accounts` flag is on.
 */
final class InvitationsController
{
    public function __construct(
        private readonly AnswerInvitations $invitations,
        private readonly TeamView $view,
    ) {}

    /**
     * The invitations waiting for the member, the newest first.
     */
    public function index(Request $request): InvitationsResource
    {
        $member = self::member($request);

        return new InvitationsResource([
            'invitations' => $this->view->invitations($this->invitations->waitingFor($member), $this->invitations->hashesOf($member), Locale::current()),
            'can_accept' => ! $this->invitations->inABusiness($member),
        ]);
    }

    /**
     * Accepts an invitation: the member joins the team with the role offered, and the owner is
     * told. Their ads show the business's "Verified business" badge from now on. Answers with the
     * team.
     *
     * @throws ApiException not_found (404), invitation_closed (409: cancelled, answered or expired), already_in_business (409), team_full (409)
     */
    public function accept(Request $request, string $id): TeamResource
    {
        $member = self::member($request);
        $this->invitations->accept($member, $id);

        return new TeamResource($this->view->of($member, Locale::current()) ?? throw new ApiException('no_team', 'business::errors.no_team', 404));
    }

    /**
     * Declines an invitation. Nobody is told. 204.
     *
     * @throws ApiException not_found (404), invitation_closed (409)
     */
    public function decline(Request $request, string $id): Response
    {
        $this->invitations->decline(self::member($request), $id);

        return response()->noContent();
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
