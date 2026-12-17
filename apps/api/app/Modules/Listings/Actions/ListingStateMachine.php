<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\TeamAdMove;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\Actor;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way an ad changes status (K-2-01). It checks that the move is allowed for who makes it
 * (ListingStatus), sets the dates that go with it, writes the status history, and announces the
 * change once it is saved (ListingStatusChanged). Staff decisions come through approve(),
 * returnToSeller() and remove(), which also write the audit log.
 *
 * A staff return or removal names a published rule that fits it (BR7, K-2-18): a return needs a
 * rule the seller can fix; a removal, a rule for what cannot be published or for the account.
 *
 * Dates: going live for the first time sets published_at; approval, reinstatement and renewal
 * start the category's lifetime again (60 days, rentals 30: BR3); resuming a paused ad keeps its
 * end date.
 *
 * A returned or removed ad goes live again only through reinstate(): an appeal or a second look
 * found the decision wrong (K-2-19).
 */
final class ListingStateMachine implements ListingLifecycle
{
    /** A published rule's form, as in data/policy: a letter and two digits (P01, C04). */
    private const string RULE_CODE = '/^[A-Z]\d{2}$/';

    public function __construct(
        private readonly Categories $categories,
        private readonly AuditLog $audit,
        private readonly RuleCodes $rules,
    ) {}

    public function approve(string $publicId, int $staffId): void
    {
        $listing = $this->find($publicId);
        $from = $listing->status;
        $this->move($listing, ListingStatus::Live, Actor::staff($staffId));
        $this->audit->record('listings.listing.approved', 'listing', $listing->id, before: ['status' => $from->value], after: ['status' => ListingStatus::Live->value], actor: Actor::staff($staffId));
    }

    public function approveByRules(string $publicId): void
    {
        $listing = $this->find($publicId);
        $from = $listing->status;
        $this->move($listing, ListingStatus::Live, Actor::system());
        $this->audit->record('listings.listing.approved_by_rules', 'listing', $listing->id, before: ['status' => $from->value], after: ['status' => ListingStatus::Live->value], actor: Actor::system());
    }

    public function returnToSeller(string $publicId, int $staffId, string $ruleCode, string $reason): void
    {
        $listing = $this->find($publicId);
        $from = $listing->status;
        $this->move($listing, ListingStatus::Returned, Actor::staff($staffId), $ruleCode, $reason);
        $this->audit->record('listings.listing.returned', 'listing', $listing->id, before: ['status' => $from->value], after: ['status' => ListingStatus::Returned->value, 'rule_code' => $ruleCode], reason: $reason, actor: Actor::staff($staffId));
    }

    public function remove(string $publicId, int $staffId, string $ruleCode, string $reason): void
    {
        $listing = $this->find($publicId);
        $from = $listing->status;
        $this->move($listing, ListingStatus::Removed, Actor::staff($staffId), $ruleCode, $reason);
        $this->audit->record('listings.listing.removed', 'listing', $listing->id, before: ['status' => $from->value], after: ['status' => ListingStatus::Removed->value, 'rule_code' => $ruleCode], reason: $reason, actor: Actor::staff($staffId));
    }

    public function expireDue(): int
    {
        $this->renewDue();
        $count = 0;
        Listing::query()
            ->whereIn('status', [ListingStatus::Live->value, ListingStatus::Paused->value])
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(200, function ($listings) use (&$count): void {
                foreach ($listings as $listing) {
                    $this->move($listing, ListingStatus::Expired, Actor::system());
                    $count++;
                }
            });

        return $count;
    }

    /**
     * A business's live ads that end now and run again by themselves (K-5-07, BIZ-09; BR3: free),
     * up to `listings.auto_renew.max` times in a row [A]. Each gets a new lifetime, as a renewal by
     * its seller would, without leaving the site: its status and history stay as they are, and its
     * reminders are due again. One held off the site, or past the count, ends as usual. Returns how
     * many.
     */
    public function renewDue(): int
    {
        $count = 0;
        self::renewable()->where('expires_at', '<=', now())->orderBy('id')
            ->chunkById(200, function ($listings) use (&$count): void {
                foreach ($listings as $listing) {
                    $renewed = DB::transaction(function () use ($listing): ?Listing {
                        $locked = self::renewable()->whereKey($listing->id)->where('expires_at', '<=', now())->lockForUpdate()->first();
                        if ($locked === null) {
                            return null;
                        }
                        $days = $this->categories->postingById($locked->category_id)->lifetimeDays ?? 60;
                        $locked->forceFill([
                            'expires_at' => now()->toImmutable()->addDays($days),
                            'reminded_days' => null,
                            'renewed_count' => $locked->renewed_count + 1,
                            'auto_renewals' => $locked->auto_renewals + 1,
                        ])->save();

                        return $locked;
                    });
                    if ($renewed !== null) {
                        event(new ListingUpdated($renewed->id, $renewed->public_id, $renewed->user_id));
                        $count++;
                    }
                }
            });

        return $count;
    }

    /**
     * Live business ads set to run again by themselves, not held, with renewals left.
     *
     * @return Builder<Listing>
     */
    public static function renewable(): Builder
    {
        return Listing::query()->where('status', ListingStatus::Live->value)->where('auto_renew', true)
            ->where('seller_kind', 'trader')->whereNull('held_at')
            ->where('auto_renewals', '<', (int) config('listings.auto_renew.max'));
    }

    /** The seller sends a finished ad, or a fixed returned one, for review. */
    public function submit(Listing $listing, int $sellerId): Listing
    {
        return $this->move($listing, ListingStatus::PendingReview, Actor::user($sellerId));
    }

    public function pause(Listing $listing, int $sellerId): Listing
    {
        return $this->move($listing, ListingStatus::Paused, Actor::user($sellerId));
    }

    public function resume(Listing $listing, int $sellerId): Listing
    {
        return $this->move($listing, ListingStatus::Live, Actor::user($sellerId));
    }

    public function markSold(Listing $listing, int $sellerId): Listing
    {
        return $this->move($listing, ListingStatus::Sold, Actor::user($sellerId));
    }

    /** An expired ad runs again, free, for its category's lifetime (BR3). */
    public function renew(Listing $listing, int $sellerId): Listing
    {
        return $this->move($listing, ListingStatus::Live, Actor::user($sellerId));
    }

    /**
     * @throws ApiException listing_move_not_allowed (409), not_found (404: another member's ad)
     * @throws ValidationException rule_code, reason (a staff return or removal)
     */
    public function move(Listing $listing, ListingStatus $to, Actor $actor, ?string $ruleCode = null, ?string $note = null): Listing
    {
        $note = $note === null ? null : Text::normalize($note);
        if ($actor->type === ActorType::Staff && $to->needsRule()) {
            $this->checkRule($to, $ruleCode, $note);
        }

        return $this->transition($listing, $to, $actor, $ruleCode, $note, $this->sellerMayMove($to, $actor));
    }

    /**
     * A seller's move made by someone in their business's team (K-5-05): pause, put back, mark
     * sold or renew, under the same rules as the seller's own. Business decided that the member
     * may manage these sellers' ads; the history names the member who made the move.
     *
     * The ad must have one of the statuses the move starts from, so that "put back on the site"
     * never renews an ad that ended meanwhile.
     *
     * @param  list<int>  $sellerIds  the sellers whose ads the member may manage now
     *
     * @throws ApiException listing_move_not_allowed (409), not_found (404: not one of those sellers' ads)
     */
    public function moveForTeam(Listing $listing, TeamAdMove $move, int $memberId, array $sellerIds): Listing
    {
        $to = $move->target();
        $actor = Actor::user($memberId);
        $sellerMay = $this->sellerMayMove($to, $actor);

        return $this->transition($listing, $to, $actor, null, null, static fn (Listing $locked, ListingStatus $from): bool => in_array($from, $move->startsFrom(), true) && $sellerMay($locked, $from), $sellerIds);
    }

    public function reinstate(string $publicId, int $staffId, string $reason): void
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('listings::errors.reason_required')]);
        }
        $listing = $this->find($publicId);
        $from = $listing->status;
        $this->transition($listing, ListingStatus::Live, Actor::staff($staffId), null, $reason, static fn (Listing $locked, ListingStatus $status): bool => $status->canBeReinstated());
        $this->audit->record('listings.listing.reinstated', 'listing', $listing->id, before: ['status' => $from->value], after: ['status' => ListingStatus::Live->value], reason: $reason, actor: Actor::staff($staffId));
    }

    /**
     * What a member may do with an ad: the moves a seller may make, except putting back on the site
     * a paused ad whose time has run out (it is renewed once it has ended).
     *
     * @return Closure(Listing, ListingStatus): bool
     */
    private function sellerMayMove(ListingStatus $to, Actor $actor): Closure
    {
        return fn (Listing $locked, ListingStatus $from): bool => $from->canMoveTo($to, $actor->type)
            && ! ($from === ListingStatus::Paused && $to === ListingStatus::Live && $this->ended($locked));
    }

    /**
     * Makes one move under a lock, if `$allowed` says it may happen from the status the ad has then.
     * A member moves only their own ads, or, in a business's team, those of `$sellerIds` (K-5-05).
     *
     * @param  Closure(Listing, ListingStatus): bool  $allowed
     * @param  list<int>|null  $sellerIds  whose ads a member may move; null: only their own
     *
     * @throws ApiException listing_move_not_allowed (409), not_found (404: another member's ad)
     */
    private function transition(Listing $listing, ListingStatus $to, Actor $actor, ?string $ruleCode, ?string $note, Closure $allowed, ?array $sellerIds = null): Listing
    {
        [$listing, $from] = DB::transaction(function () use ($listing, $to, $actor, $ruleCode, $note, $allowed, $sellerIds): array {
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $from = $listing->status;

            if ($actor->type === ActorType::User && ! in_array($listing->user_id, $sellerIds ?? [$actor->id], true)) {
                throw new ApiException('not_found', 'errors.not_found', 404);
            }
            if (! $allowed($listing, $from)) {
                throw new ApiException('listing_move_not_allowed', 'listings::errors.move_not_allowed', 409);
            }

            $this->applyDates($listing, $from, $to);
            // Sent for review (again): the risk rules look at it as it is now (K-2-17).
            if ($to === ListingStatus::PendingReview) {
                $listing->risk_score = null;
                $listing->review_queue = null;
            }
            $listing->status = $to;
            $listing->save();

            ListingStatusChange::query()->create([
                'listing_id' => $listing->id,
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => $actor->type,
                'actor_id' => $actor->id,
                'rule_code' => $to->needsRule() ? $ruleCode : null,
                'note' => $note,
                'created_at' => now(),
            ]);

            return [$listing, $from];
        });

        event(new ListingStatusChanged($listing->id, $listing->public_id, $listing->user_id, $from, $to));

        return $listing;
    }

    private function applyDates(Listing $listing, ListingStatus $from, ListingStatus $to): void
    {
        if ($to === ListingStatus::Live) {
            $listing->published_at ??= now()->toImmutable();
            // Approval (first time, or after a fix) and renewal start the lifetime again; resuming keeps it.
            if ($from !== ListingStatus::Paused) {
                $days = $this->categories->postingById($listing->category_id)->lifetimeDays ?? 60;
                $listing->expires_at = now()->toImmutable()->addDays($days);
                // A new lifetime: its reminders are due again (K-2-15).
                $listing->reminded_days = null;
            }
            if ($from === ListingStatus::Expired) {
                $listing->renewed_count++;
            }
        }
        if ($to === ListingStatus::Sold) {
            $listing->sold_at = now()->toImmutable();
        }
        // Sold or removed: nothing is held for a buyer, and nothing runs again (K-5-07).
        if ($to->isFinal()) {
            $listing->reserved_at = null;
            $listing->auto_renew = false;
        }
    }

    private function ended(Listing $listing): bool
    {
        return $listing->expires_at !== null && $listing->expires_at->lessThanOrEqualTo(now());
    }

    /** @throws ValidationException */
    private function checkRule(ListingStatus $to, ?string $ruleCode, ?string $note): void
    {
        $errors = [];
        $rule = $ruleCode === null || preg_match(self::RULE_CODE, $ruleCode) !== 1 ? null : $this->rules->find($ruleCode);
        if ($rule === null || ! $rule->active) {
            $errors['rule_code'] = __('listings::errors.rule_required');
        } elseif ($to === ListingStatus::Returned && ! $rule->returns()) {
            $errors['rule_code'] = __('listings::errors.rule_not_for_return', ['code' => $rule->code]);
        } elseif ($to === ListingStatus::Removed && ! $rule->removes()) {
            $errors['rule_code'] = __('listings::errors.rule_not_for_removal', ['code' => $rule->code]);
        }
        if ($note === null || Text::length($note) < 10) {
            $errors['reason'] = __('listings::errors.reason_required');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function find(string $publicId): Listing
    {
        return Listing::query()->where('public_id', $publicId)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }
}
