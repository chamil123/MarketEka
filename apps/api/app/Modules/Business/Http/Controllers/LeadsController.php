<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\LeadInbox;
use App\Modules\Business\Contracts\LeadSource;
use App\Modules\Business\Contracts\LeadStatus;
use App\Modules\Business\Http\Resources\LeadResource;
use App\Modules\Business\Http\Resources\LeadsView;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A business's lead inbox (K-5-04, BIZ-05; 09 §5.10): one inbox for its team of the buyers who
 * chatted, saw the number or opened WhatsApp about its ads, one lead per ad and buyer. The owner
 * and managers see and give out every lead; an agent sees the leads on their own ads and those
 * given to them. Only for a verified business's team, while the `business_accounts` flag is on.
 */
final class LeadsController
{
    public function __construct(
        private readonly LeadInbox $leads,
        private readonly LeadsView $view,
    ) {}

    /**
     * The leads the member may see, the latest activity first, a page at a time.
     *
     * Filters: `status`, `source` (the buyer used that way), `assignee` (`mine`, `unassigned`, or
     * a team member's id) and `ad` (an ad's id). `meta.counts` counts every lead the member may
     * see by status; `meta.summary` is the overview: leads since midnight (Sri Lanka's time),
     * those waiting for an answer, those waiting over `unanswered_minutes`, and the typical time to
     * a first answer once enough were answered. `meta.team` is who a lead can be given to (for
     * the owner and managers).
     *
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(LeadStatus::values())],
            'source' => ['sometimes', 'string', Rule::in(LeadSource::values())],
            // mine, unassigned, or a team member's id.
            'assignee' => ['sometimes', 'string', 'max:26'],
            // An ad's id.
            'ad' => ['sometimes', 'string', 'size:26'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $seat = $this->leads->seat(self::member($request));
        /** @var array{status?: string, source?: string, assignee?: string, ad?: string, page?: int|string} $data */
        $page = $this->view->page($seat, $data, Locale::current());

        return response()->json([
            'data' => LeadResource::collection($page['rows']),
            'meta' => [
                'page' => $page['page'],
                'last_page' => $page['last_page'],
                'total' => $page['total'],
                // Every lead the member may see, by status.
                'counts' => $page['counts'],
                // The overview: leads since midnight, waiting for an answer, waiting over `unanswered_minutes`, and the typical seconds to a first answer (null until enough were answered).
                'summary' => $page['summary'],
                // The member may give leads to someone (the owner and managers).
                'can_assign' => $page['can_assign'],
                /** @var list<array{id: string, name: string|null, role: 'owner'|'manager'|'agent', role_label: string, you: bool}> Who a lead can be given to: everyone in the team, for the owner and managers; empty for an agent. */
                'team' => $page['team'],
            ],
        ]);
    }

    /**
     * Changes a lead: its `status` (the owner and managers, the person it is given to, or the
     * agent whose ad it is while it is given to no one), and who it is given to, `assignee` (a
     * team member's id, or null for no one; the owner and managers). Marking it contacted or closed
     * ends the buyer's wait. Answers the lead.
     *
     * @throws ValidationException status, assignee
     * @throws ApiException no_team (404), business_not_verified (409), not_found, lead_not_yours (403), not_lead_manager (403)
     */
    public function update(Request $request, string $id): LeadResource
    {
        $data = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(LeadStatus::values())],
            // A team member's id; null gives the lead to no one.
            'assignee' => ['sometimes', 'nullable', 'string', 'size:26'],
        ]);
        $seat = $this->leads->seat(self::member($request));
        $lead = $this->leads->find($seat, $id);
        if (array_key_exists('assignee', $data)) {
            $this->leads->assign($seat, $lead, $data['assignee'] === null ? null : (string) $data['assignee']);
        }
        if (isset($data['status'])) {
            $this->leads->changeStatus($seat, $lead, LeadStatus::from((string) $data['status']));
        }

        return new LeadResource($this->view->one($seat, $lead->refresh(), Locale::current()));
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
