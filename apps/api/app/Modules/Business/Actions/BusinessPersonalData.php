<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\LeadSource;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessBranch;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessLead;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\ImportJob;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdCards;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;
use Illuminate\Support\Collection;

/**
 * Businesses' part of a member's data (K-4-18, K-5-01, K-5-02, K-5-03; 11 §9): the business they
 * own, with its shop page, the business whose team they work for, and the invitations to a team
 * they sent or that were sent to their numbers (without anyone's number).
 *
 * The owner's copy also holds the business's leads (K-5-04): each with the ad, the buyer's shown
 * name and how and when they got in touch, never their number [A]. A buyer's copy holds the leads
 * about them: the business, the ad, how and when, and where the lead stands [A]. A member's copy
 * also lists the stock files they uploaded (K-5-06): the file's name, when, and how many rows and
 * drafts; the drafts themselves are in the ads' part.
 *
 * Closing the account closes the business they own, which ends its team and cancels its
 * invitations; a member of a team leaves it (and its leads, K-5-04). Erasing deletes the business
 * with its members, branches, invitations and leads, their place in a team, the invitations they
 * sent or answered, the leads about them as a buyer and those on their ads, and gives the leads
 * given to them to no one. The papers and the decision are Identity's part.
 */
final readonly class BusinessPersonalData implements PersonalData
{
    public function __construct(
        private Places $places,
        private ShopLogos $logos,
        private ManageTeam $team,
        private AnswerInvitations $invitations,
        private Affiliations $affiliations,
        private AdCards $cards,
        private Members $members,
    ) {}

    public function name(): string
    {
        return 'business';
    }

    public function export(int $memberId): array
    {
        $memberships = BusinessMember::query()->where('user_id', $memberId)->get()->keyBy('business_id');
        $sent = BusinessInvitation::query()->with('business')->where('invited_by', $memberId)->orderBy('id')->get();
        $hashes = array_keys($this->invitations->hashesOf($memberId));
        $received = BusinessInvitation::query()->with('business')
            ->where(static fn ($query) => $query->where('user_id', $memberId)->orWhere(static fn ($query) => $query->whereIn('phone_hash', $hashes)->where('status', BusinessInvitation::PENDING)))
            ->orderBy('id')->get();
        $owned = $memberships->filter(static fn (BusinessMember $membership): bool => $membership->role === BusinessMember::OWNER)->keys()->all();
        $leads = BusinessLead::query()->whereIn('business_id', $owned)->orderBy('id')->get();
        $about = BusinessLead::query()->where('buyer_id', $memberId)->orderBy('id')->get();
        $imports = ImportJob::query()->where('user_id', $memberId)->orderBy('id')->get();
        if ($memberships->isEmpty() && $sent->isEmpty() && $received->isEmpty() && $about->isEmpty() && $imports->isEmpty()) {
            return [];
        }

        $data = [];
        if ($memberships->isNotEmpty()) {
            $data['businesses'] = Business::query()->whereIn('id', $memberships->keys()->all())->orderBy('id')->get()->map(function (Business $business) use ($memberships): array {
                $membership = $memberships->get($business->id);
                $owner = $membership?->role === BusinessMember::OWNER;

                return [
                    'id' => $business->public_id,
                    'name' => $business->name,
                    'role' => (string) $membership?->role,
                    // Since when they own it or work for it (K-5-02).
                    'joined_at' => $membership?->created_at?->toIso8601ZuluString(),
                    'verification' => $business->verification_status,
                    'verified_at' => $business->verified_at?->toIso8601ZuluString(),
                    'status' => $business->status,
                    // What only its owner gave: the papers' details and the shop page (K-5-03).
                    ...($owner ? [
                        'type' => $business->type->value,
                        'registration_no' => $business->registration_no,
                        'city' => $business->city_id === null ? null : $this->places->find($business->city_id)?->name(Locale::English),
                        'created_at' => $business->created_at->toIso8601ZuluString(),
                        'about' => $business->about,
                        'hours' => $business->hours,
                        'branches' => $business->branches->map(fn (BusinessBranch $branch): array => [
                            'name' => $branch->name,
                            'city' => $this->places->find($branch->city_id)?->name(Locale::English),
                            'address' => $branch->address,
                        ])->values()->all(),
                    ] : []),
                ];
            })->all();
        }
        if ($sent->isNotEmpty()) {
            $data['team_invitations_sent'] = $sent->map(static fn (BusinessInvitation $invitation): array => self::invitation($invitation))->all();
        }
        if ($received->isNotEmpty()) {
            $data['team_invitations_received'] = $received->map(static fn (BusinessInvitation $invitation): array => self::invitation($invitation))->all();
        }
        if ($leads->isNotEmpty()) {
            $data['business_leads'] = $this->leads($leads, true);
        }
        if ($about->isNotEmpty()) {
            $data['leads_about_you'] = $this->leads($about, false);
        }
        if ($imports->isNotEmpty()) {
            $data['stock_files'] = $imports->map(static fn (ImportJob $job): array => [
                'id' => $job->public_id,
                'file_name' => $job->file_name,
                'status' => $job->status,
                'rows' => $job->total,
                'drafts_made' => $job->created,
                'uploaded_at' => $job->created_at?->toIso8601ZuluString(),
            ])->values()->all();
        }

        return $data;
    }

    /**
     * Leads for a copy (K-5-04): for the owner, with the buyer's shown name and who it was given
     * to; for the buyer, with the business's name. Never a number.
     *
     * @param  Collection<int, BusinessLead>  $leads
     * @return list<array<string, mixed>>
     */
    private function leads(Collection $leads, bool $forOwner): array
    {
        $cards = $this->cards->ofListings($leads->pluck('listing_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all(), Locale::English);
        $names = Business::query()->whereIn('id', $leads->pluck('business_id')->unique()->all())->pluck('name', 'id')->all();
        $rows = [];
        foreach ($leads as $lead) {
            $ways = [];
            foreach (LeadSource::cases() as $source) {
                $first = $lead->firstAt($source);
                if ($first !== null) {
                    $ways[] = ['how' => $source->value, 'first_at' => $first->toIso8601ZuluString(), 'last_at' => ($lead->lastAt($source) ?? $first)->toIso8601ZuluString()];
                }
            }
            $rows[] = [
                'id' => $lead->public_id,
                ...($forOwner
                    ? ['buyer' => $this->members->find($lead->buyer_id)?->displayName, 'given_to' => $lead->assigned_member_id === null ? null : $this->members->find($lead->assigned_member_id)?->displayName]
                    : ['business' => $names[$lead->business_id] ?? null]),
                'ad' => ($cards[$lead->listing_id] ?? null)?->publicId,
                'ad_title' => ($cards[$lead->listing_id] ?? null)?->title,
                'ways' => $ways,
                'status' => $lead->status->value,
                'started_at' => $lead->created_at->toIso8601ZuluString(),
                'last_activity_at' => $lead->last_activity_at->toIso8601ZuluString(),
            ];
        }

        return $rows;
    }

    public function close(int $memberId): void
    {
        foreach (Business::query()->where('owner_user_id', $memberId)->pluck('id') as $businessId) {
            $this->team->dissolve((int) $businessId);
        }
        Business::query()->where('owner_user_id', $memberId)->update(['status' => 'closed', 'updated_at' => now()]);
        // A member of another business's team leaves it (K-5-02); its owner is told.
        if (BusinessMember::query()->where('user_id', $memberId)->where('role', '!=', BusinessMember::OWNER)->exists()) {
            $this->team->leave($memberId);
        }
    }

    public function erase(int $memberId): int
    {
        // Its owner's business goes with its members, branches and invitations (cascade), and its
        // logo's files; a place in another team goes too, with the invitations they sent or answered.
        foreach (Business::query()->where('owner_user_id', $memberId)->whereNotNull('logo_key')->pluck('logo_key') as $key) {
            $this->logos->delete((string) $key);
        }
        foreach (Business::query()->where('owner_user_id', $memberId)->pluck('id') as $businessId) {
            $this->team->dissolve((int) $businessId);
        }
        $this->affiliations->leave($memberId);
        BusinessLead::query()->where('assigned_member_id', $memberId)->update(['assigned_member_id' => null]);

        return BusinessLead::query()->where('buyer_id', $memberId)->orWhere('seller_id', $memberId)->delete()
            // The stock files they uploaded, with their rows (cascade).
            + ImportJob::query()->where('user_id', $memberId)->delete()
            + Business::query()->where('owner_user_id', $memberId)->delete()
            + BusinessMember::query()->where('user_id', $memberId)->delete()
            + BusinessInvitation::query()->where(static fn ($query) => $query->where('invited_by', $memberId)->orWhere('user_id', $memberId))->delete();
    }

    /** @return array{business: string, role: string, status: string, sent_at: string, expires_at: string, answered_at: string|null} */
    private static function invitation(BusinessInvitation $invitation): array
    {
        return [
            'business' => $invitation->business->name,
            'role' => $invitation->role->value,
            'status' => $invitation->status === BusinessInvitation::PENDING && ! $invitation->isOpen() ? 'expired' : $invitation->status,
            'sent_at' => $invitation->created_at->toIso8601ZuluString(),
            'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
            'answered_at' => $invitation->responded_at?->toIso8601ZuluString(),
        ];
    }
}
