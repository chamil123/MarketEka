<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\Leads;
use App\Modules\Business\Contracts\LeadSource;
use App\Modules\Business\Contracts\LeadStatus;
use App\Modules\Business\Events\LeadUnanswered;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessLead;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Messaging\Contracts\ConversationParties;
use App\Shared\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The lead inbox (K-5-04, BIZ-05; 09 §5.10): one inbox for a business's team, of the buyers who
 * got in touch about its ads by chat, by the number shown or by WhatsApp.
 *
 * - One lead per business, ad and buyer, whichever ways they used, each with its first and last
 *   time. Only a signed-in buyer makes one (a guest's reveal has no one to answer), only about the
 *   ad of someone in the team of a verified, open business, while business accounts are on. Leads
 *   start when K-5-04 does: nothing is filled from before [A]. A team member's own contact with a
 *   colleague's ad is not a lead.
 * - Status: new, then contacted once someone on the business's side answers in chat; closed when
 *   the team says so. A buyer in touch again opens a closed lead again [A]. Marking a lead
 *   contacted or closed by hand ends its wait (it was answered another way) [A].
 * - Assignment: the owner and the managers give a lead to anyone in the team, or take it back. A
 *   member who leaves the team loses their leads: those given to them are given to no one, those on
 *   their ads leave the business's inbox (the ads are theirs again) [A].
 * - A wait: the buyer's oldest message without an answer. Past `members.leads.unanswered_minutes`
 *   the team is told once per wait (LeadUnanswered): the person the lead is given to, or else the
 *   owner, the managers and the ad's seller [A].
 */
final readonly class LeadInbox implements Leads
{
    public function __construct(
        private TeamSeats $seats,
        private Members $members,
        private Markets $markets,
    ) {}

    /**
     * A message in a business's conversation (Messaging's MessageSent): the buyer's makes or
     * updates the lead and starts a wait; one from the business's side answers it.
     */
    public function recordMessage(ConversationParties $conversation, int $senderId, CarbonImmutable $at): void
    {
        if ($conversation->businessId === null) {
            return;
        }
        $business = $this->seats->open($conversation->businessId);
        $team = $business === null ? [] : TeamSeats::team($business->id);
        if ($business === null || ! in_array($conversation->sellerId, $team, true) || in_array($conversation->buyerId, $team, true)) {
            return;
        }
        if ($senderId === $conversation->buyerId) {
            $this->touch($business->id, $conversation->listingId, $conversation->sellerId, $conversation->buyerId, LeadSource::Chat, $at, $conversation->publicId);

            return;
        }
        $this->answered($business->id, $conversation->listingId, $conversation->buyerId, $at);
    }

    /** A signed-in buyer saw the number of a business's ad, or opened WhatsApp on it (Messaging's ContactRevealed). */
    public function recordReveal(int $listingId, int $sellerId, int $buyerId, LeadSource $source, CarbonImmutable $at): void
    {
        $business = $this->seats->businessOf($sellerId);
        if ($business === null || in_array($buyerId, TeamSeats::team($business->id), true)) {
            return;
        }
        $this->touch($business->id, $listingId, $sellerId, $buyerId, $source, $at, null);
    }

    /**
     * The member's place in a verified business's team, for the inbox.
     *
     * @throws ApiException no_team (404: in no business), business_not_verified (409: theirs is not verified and open)
     */
    public function seat(int $memberId): TeamSeat
    {
        return $this->seats->required($memberId, 'business::errors.leads_not_verified');
    }

    /**
     * A lead the member may see.
     *
     * @throws ApiException not_found
     */
    public function find(TeamSeat $seat, string $leadId): BusinessLead
    {
        $lead = BusinessLead::query()->where('public_id', $leadId)->where('business_id', $seat->business->id)->first();
        if ($lead === null || ! $seat->mayAnswer($lead)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return $lead;
    }

    /**
     * @throws ApiException not_found, lead_not_yours (403)
     */
    public function changeStatus(TeamSeat $seat, BusinessLead $lead, LeadStatus $status): void
    {
        if (! $seat->mayChangeStatus($lead)) {
            throw new ApiException('lead_not_yours', 'business::errors.lead_not_yours', 403);
        }
        $lead->forceFill([
            'status' => $status,
            // Answered another way (a call, a visit), or done with: no longer waiting [A].
            'waiting_since' => $status === LeadStatus::New ? $lead->waiting_since : null,
        ])->save();
    }

    /**
     * Gives the lead to someone in the team (by their public id), or to no one.
     *
     * @throws ApiException not_lead_manager (403)
     * @throws ValidationException assignee: not someone in the team with an active account
     */
    public function assign(TeamSeat $seat, BusinessLead $lead, ?string $assigneeId): void
    {
        if (! $seat->mayAssign()) {
            throw new ApiException('not_lead_manager', 'business::errors.not_lead_manager', 403);
        }
        $assignee = null;
        if ($assigneeId !== null) {
            $member = $this->members->findByPublicId($assigneeId);
            if ($member === null || ! $member->isActive() || ! in_array($member->id, $seat->team, true)) {
                throw ValidationException::withMessages(['assignee' => __('business::errors.lead_assignee')]);
            }
            $assignee = $member->id;
        }
        $lead->forceFill(['assigned_member_id' => $assignee])->save();
    }

    /**
     * The leads the member may see: all of the business's for the owner and managers, an agent's
     * own and those given to them; only about the ads of people in the team now.
     *
     * @return Builder<BusinessLead>
     */
    public static function visibleTo(TeamSeat $seat): Builder
    {
        return BusinessLead::query()->where('business_id', $seat->business->id)->whereIn('seller_id', $seat->team)
            ->when(! $seat->seesAll(), static fn (Builder $query) => $query->where(static fn (Builder $mine) => $mine
                ->where('seller_id', $seat->memberId)->orWhere('assigned_member_id', $seat->memberId)));
    }

    /**
     * The inbox's overview (09 §5.10) for the leads the member may see: leads since midnight in the
     * market's time, those waiting for an answer and those waiting longer than
     * `unanswered_minutes`, and the typical time to a first answer (the median over
     * `response_days`, once `response_min` leads were answered) [A].
     *
     * @return array{today: int, unanswered: int, overdue: int, response_seconds: int|null, unanswered_minutes: int}
     */
    public function summary(TeamSeat $seat): array
    {
        $minutes = self::unansweredMinutes();
        $midnight = CarbonImmutable::now($this->markets->default()->timezone)->startOfDay()->utc();
        $waiting = static fn (): Builder => self::visibleTo($seat)->whereNotNull('waiting_since')->where('status', '!=', LeadStatus::Closed->value);

        /** @var Collection<int, BusinessLead> $answered */
        $answered = self::visibleTo($seat)->whereNotNull('answered_at')->whereNotNull('chat_first_at')
            ->where('answered_at', '>=', now()->subDays(max(1, (int) config('members.leads.response_days'))))
            ->orderByDesc('answered_at')->limit(2000)->get(['chat_first_at', 'answered_at']);
        $seconds = $answered->map(static fn (BusinessLead $lead): int => max(0, (int) $lead->chat_first_at?->diffInSeconds($lead->answered_at)))->sort()->values()->all();

        return [
            'today' => self::visibleTo($seat)->where('created_at', '>=', $midnight)->count(),
            'unanswered' => $waiting()->count(),
            'overdue' => $waiting()->where('waiting_since', '<=', now()->subMinutes($minutes))->count(),
            'response_seconds' => count($seconds) >= max(1, (int) config('members.leads.response_min')) ? self::median($seconds) : null,
            'unanswered_minutes' => $minutes,
        ];
    }

    /**
     * A member left the business's team, or was removed (K-5-02): the leads given to them are
     * given to no one, and those on their ads leave the inbox.
     */
    public static function forgetMember(int $businessId, int $memberId): void
    {
        BusinessLead::query()->where('business_id', $businessId)->where('assigned_member_id', $memberId)->update(['assigned_member_id' => null]);
        BusinessLead::query()->where('business_id', $businessId)->where('seller_id', $memberId)->delete();
    }

    /**
     * Tells the team of every lead whose buyer has waited longer than `unanswered_minutes`, once a
     * wait (`business:lead-alerts`). Nothing while business accounts are off.
     *
     * @return int the leads told about
     */
    public function alertUnanswered(): int
    {
        $told = 0;
        $businesses = [];
        // A wait's alert comes at least `unanswered_minutes` after it began: one told at or before
        // the wait began was about an earlier wait.
        $due = static fn (Builder $query): Builder => $query->whereNotNull('waiting_since')
            ->where('waiting_since', '<=', now()->subMinutes(self::unansweredMinutes()))
            ->where('status', '!=', LeadStatus::Closed->value)
            ->where(static fn (Builder $once) => $once->whereNull('alerted_at')->orWhereColumn('alerted_at', '<=', 'waiting_since'));

        $due(BusinessLead::query())->chunkById(200, function (Collection $leads) use (&$told, &$businesses, $due): void {
            foreach ($leads as $lead) {
                /** @var BusinessLead $lead */
                $businesses[$lead->business_id] ??= $this->seats->open($lead->business_id) ?? false;
                $business = $businesses[$lead->business_id];
                $recipients = $business instanceof Business ? self::alerted($business, $lead) : [];
                if ($recipients === []) {
                    continue;
                }
                // Claimed once, even if two runs overlap.
                if ($due(BusinessLead::query()->whereKey($lead->id))->update(['alerted_at' => now()]) === 0) {
                    continue;
                }
                event(new LeadUnanswered($lead->public_id, $lead->business_id, $lead->listing_id, $lead->buyer_id, $lead->conversation_ref, $recipients, $lead->waiting_since ?? now()->toImmutable(), self::unansweredMinutes()));
                $told++;
            }
        });

        return $told;
    }

    public function assigneeOf(string $conversationRef): ?int
    {
        $lead = BusinessLead::query()->where('conversation_ref', $conversationRef)->whereNotNull('assigned_member_id')->first();
        if ($lead === null || $lead->assigned_member_id === null || $this->seats->open($lead->business_id) === null) {
            return null;
        }
        $team = TeamSeats::team($lead->business_id);

        return in_array($lead->assigned_member_id, $team, true) && in_array($lead->seller_id, $team, true) ? $lead->assigned_member_id : null;
    }

    public static function unansweredMinutes(): int
    {
        return max(1, (int) config('members.leads.unanswered_minutes'));
    }

    /**
     * Who is told that a lead waits: the person it is given to, or else the owner, the managers
     * and the ad's seller [A]; no one when the ad's seller has left the team.
     *
     * @return list<int>
     */
    private static function alerted(Business $business, BusinessLead $lead): array
    {
        $members = BusinessMember::query()->where('business_id', $business->id)->get(['user_id', 'role']);
        $team = $members->pluck('user_id')->map(static fn (mixed $id): int => (int) $id)->all();
        if (! in_array($lead->seller_id, $team, true)) {
            return [];
        }
        if ($lead->assigned_member_id !== null && in_array($lead->assigned_member_id, $team, true)) {
            return [$lead->assigned_member_id];
        }
        $ids = $members->where('role', '!=', 'agent')->pluck('user_id')->map(static fn (mixed $id): int => (int) $id)->all();

        return array_values(array_unique([...$ids, $lead->seller_id]));
    }

    /**
     * A buyer got in touch this way: makes the lead, or adds the way and its time to it. A message
     * starts a wait, if none runs; a closed lead opens again [A].
     */
    private function touch(int $businessId, int $listingId, int $sellerId, int $buyerId, LeadSource $source, CarbonImmutable $at, ?string $conversationRef): void
    {
        $key = ['business_id' => $businessId, 'listing_id' => $listingId, 'buyer_id' => $buyerId];
        if (! BusinessLead::query()->where($key)->exists()) {
            try {
                BusinessLead::query()->create([
                    ...$key,
                    'seller_id' => $sellerId,
                    'conversation_ref' => $conversationRef,
                    $source->firstColumn() => $at,
                    $source->lastColumn() => $at,
                    'status' => LeadStatus::New,
                    'waiting_since' => $source === LeadSource::Chat ? $at : null,
                    'last_activity_at' => $at,
                ]);

                return;
            } catch (UniqueConstraintViolationException) {
                // The same buyer twice at once: the other request made it; add to it.
            }
        }
        DB::transaction(static function () use ($key, $source, $at, $conversationRef): void {
            $lead = BusinessLead::query()->where($key)->lockForUpdate()->firstOrFail();
            $first = $lead->firstAt($source);
            $last = $lead->lastAt($source);
            $changes = [
                $source->firstColumn() => $first === null || $at->lessThan($first) ? $at : $first,
                $source->lastColumn() => $last === null || $at->greaterThan($last) ? $at : $last,
                'last_activity_at' => $at->greaterThan($lead->last_activity_at) ? $at : $lead->last_activity_at,
            ];
            if ($conversationRef !== null) {
                $changes['conversation_ref'] = $conversationRef;
            }
            if ($source === LeadSource::Chat && $lead->waiting_since === null) {
                $changes['waiting_since'] = $at;
            }
            if ($lead->status === LeadStatus::Closed) {
                $changes['status'] = $lead->answered_at === null ? LeadStatus::New : LeadStatus::Contacted;
            }
            $lead->forceFill($changes)->save();
        });
    }

    /** Someone on the business's side answered the buyer in chat: the wait ends, and a new lead is contacted. */
    private function answered(int $businessId, int $listingId, int $buyerId, CarbonImmutable $at): void
    {
        DB::transaction(static function () use ($businessId, $listingId, $buyerId, $at): void {
            $lead = BusinessLead::query()->where('business_id', $businessId)->where('listing_id', $listingId)->where('buyer_id', $buyerId)->lockForUpdate()->first();
            if ($lead === null) {
                return;
            }
            $changes = [
                'answered_at' => $lead->answered_at ?? $at,
                'last_activity_at' => $at->greaterThan($lead->last_activity_at) ? $at : $lead->last_activity_at,
            ];
            if ($lead->waiting_since !== null && ! $at->lessThan($lead->waiting_since)) {
                $changes['waiting_since'] = null;
            }
            if ($lead->status === LeadStatus::New) {
                $changes['status'] = LeadStatus::Contacted;
            }
            $lead->forceFill($changes)->save();
        });
    }

    /** @param list<int> $values sorted */
    private static function median(array $values): int
    {
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : intdiv($values[$middle - 1] + $values[$middle], 2);
    }
}
