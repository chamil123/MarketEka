<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Trust\Contracts\ReportReason;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Modules\Trust\Events\ReportFiled;
use App\Modules\Trust\Models\Report;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Members' reports (TRS-01, FR-T1), with a reason and, for "something else", their own words.
 * They wait in the reports queue (K-4-08, ReportDesk), and the reporter is told it came.
 *
 * - A conversation (K-4-07, MSG-07): the other side's conduct in a conversation they are in. In a
 *   business's conversation (K-5-04), a message from the business's side is reported against the
 *   team member who wrote it, and a team member who answers it may report the buyer.
 * - An ad (K-4-08) on the site, or paused or ended (a moderator may still remove it): what it
 *   sells or says. Its seller is the member reported; nobody reports their own ad.
 * - A member (K-2-13), from their profile, while their account is not closed; nobody reports
 *   themselves.
 *
 * The same member reporting the same thing again while their report is open gets that report
 * back: one report each, and it does not count again. Otherwise each counts against `reports`
 * (config/limits.php).
 */
final class Reports
{
    public function __construct(
        private readonly Conversations $conversations,
        private readonly ListingStates $ads,
        private readonly Members $members,
        private readonly Limits $limits,
    ) {}

    /**
     * The report is new when `wasRecentlyCreated`; otherwise it is the member's open one.
     *
     * @throws ApiException not_found (not something the member may report), report_own (409: their own ad), report_self (409)
     * @throws ValidationException details (required for "something else"; at most moderation.reports.details_max letters)
     * @throws TooManyAttempts reports
     */
    public function file(int $reporterId, ReportTarget $target, string $targetId, ReportReason $reason, ?string $details, Request $request, ?string $messageId = null): Report
    {
        $text = Text::normalize($details ?? '');
        $min = (int) config('moderation.reports.details_min');
        $max = (int) config('moderation.reports.details_max');
        if (Text::length($text) > $max || ($reason->needsDetails() && Text::length($text) < $min)) {
            throw ValidationException::withMessages(['details' => __($reason->needsDetails() ? 'trust::errors.report_details' : 'trust::errors.report_details_long', ['min' => $min, 'max' => $max])]);
        }

        [$id, $subject, $publicId] = match ($target) {
            ReportTarget::Conversation => $this->conversation($targetId, $reporterId),
            ReportTarget::Ad => $this->ad($targetId, $reporterId),
            ReportTarget::Member => $this->member($targetId, $reporterId),
        };

        // One message the other side wrote, in a conversation (K-4-08): another message is another
        // report. On a business's side, the member reported is the one who wrote it (K-5-04).
        $messageRef = null;
        if ($target === ReportTarget::Conversation && $messageId !== null) {
            [$messageRef, $subject] = $this->message($id, $reporterId, $subject, $messageId);
        }

        $open = Report::query()->where('reporter_id', $reporterId)->where('target_type', $target->value)->where('target_id', $id)->where('status', Report::OPEN)
            ->where(static fn ($query) => $messageRef === null ? $query->whereNull('message_ref') : $query->where('message_ref', $messageRef))->first();
        if ($open !== null) {
            return $open;
        }
        $this->limits->hit('reports', $request);

        $report = Report::query()->create([
            'reporter_id' => $reporterId,
            'target_type' => $target->value,
            'target_id' => $id,
            'message_ref' => $messageRef,
            'subject_id' => $subject,
            'reason' => $reason->value,
            'details' => $text === '' ? null : $text,
            'details_script' => $text === '' ? null : Text::script($text)->value,
            'status' => Report::OPEN,
        ]);
        event(new ReportFiled($report->id, $reporterId, $target->value, $id, $subject, $reason->value, $report->public_id, $publicId));

        return $report;
    }

    /**
     * A conversation the member is in, and the other side, whose conduct they report.
     *
     * @return array{0: int, 1: int, 2: string}
     *
     * @throws ApiException not_found
     */
    private function conversation(string $publicId, int $reporterId): array
    {
        $conversation = $this->conversations->ofMember($publicId, $reporterId) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        return [$conversation->id, $conversation->otherThan($reporterId), $conversation->publicId];
    }

    /**
     * A message of the conversation that the other side wrote: its public id, and who wrote it.
     * The other side is the buyer for anyone on the seller's side, and for the buyer the seller or,
     * in a business's conversation, the team member who wrote (K-5-04).
     *
     * @return array{0: string, 1: int}
     *
     * @throws ApiException not_found (not in the conversation, or from the member's own side)
     */
    private function message(int $conversationId, int $reporterId, int $subjectId, string $messageId): array
    {
        $message = $this->conversations->message($conversationId, $messageId);
        $parties = $this->conversations->find($conversationId);
        if ($message === null || $parties === null || $message->senderId === $reporterId) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $fromOtherSide = $reporterId === $parties->buyerId ? $message->senderId !== $parties->buyerId : $message->senderId === $parties->buyerId;
        if (! $fromOtherSide || ($parties->businessId === null && $message->senderId !== $subjectId)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return [$message->publicId, $message->senderId];
    }

    /**
     * Another member's ad that a moderator may still remove, and its seller.
     *
     * @return array{0: int, 1: int, 2: string}
     *
     * @throws ApiException not_found, report_own
     */
    private function ad(string $publicId, int $reporterId): array
    {
        $ad = $this->ads->find($publicId);
        if ($ad === null || ! in_array($ad->status, [ListingStatus::Live, ListingStatus::Paused, ListingStatus::Expired], true)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($ad->sellerId === $reporterId) {
            throw new ApiException('report_own', 'trust::errors.report_own', 409);
        }

        return [$ad->listingId, $ad->sellerId, $ad->publicId];
    }

    /**
     * Another member whose account is not closed: both what is reported and who it is about.
     *
     * @return array{0: int, 1: int, 2: string}
     *
     * @throws ApiException not_found, report_self
     */
    private function member(string $publicId, int $reporterId): array
    {
        $member = $this->members->findByPublicId($publicId);
        if ($member === null || $member->status === MemberStatus::Deleted) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($member->id === $reporterId) {
            throw new ApiException('report_self', 'trust::errors.report_self', 409);
        }

        return [$member->id, $member->id, $member->publicId];
    }
}
