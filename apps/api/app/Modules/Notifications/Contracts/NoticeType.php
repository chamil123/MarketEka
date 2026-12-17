<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

/**
 * What a member is told (K-2-22, NTF-01; 09 §5.7 "each item says what happened and what to do").
 * Their texts are notifications::inbox.<type> in three languages; `group` is the filter of the
 * notification centre.
 */
enum NoticeType: string
{
    // Ads (K-2-08 status page, K-2-15 reminders, K-2-19 appeals)
    case AdLive = 'ad_live';
    case AdReturned = 'ad_returned';
    case AdRemoved = 'ad_removed';
    case AdReinstated = 'ad_reinstated';
    case AdEnding = 'ad_ending';
    case AdEnded = 'ad_ended';
    case AppealUpheld = 'appeal_upheld';

    // The account (K-2-21)
    case AccountWarned = 'account_warned';
    case PostingBlocked = 'posting_blocked';
    // A block from 5 strikes also takes the member's ads off the site, and its end brings them back.
    case AdsPaused = 'ads_paused';
    case AdsBack = 'ads_back';
    case AccountSuspended = 'account_suspended';
    case AccountBanned = 'account_banned';
    case AccountRestored = 'account_restored';

    // The member's own data (K-4-18): the copy they asked for can be downloaded.
    case DataExportReady = 'data_export_ready';

    // A business's verification (K-5-01): verified, not verified (with the reason on the page), or the badge withdrawn.
    case BusinessVerified = 'business_verified';
    case BusinessNotVerified = 'business_not_verified';
    case BusinessWithdrawn = 'business_withdrawn';

    // A member's identity check (K-5-10): checked, not checked (with the reason on the page), or withdrawn.
    case IdentityChecked = 'identity_checked';
    case IdentityNotChecked = 'identity_not_checked';
    case IdentityWithdrawn = 'identity_withdrawn';

    // A business's team (K-5-02): an invitation to a member who holds the number; to the owner, someone
    // joined or left; to a member, they were removed (or the business closed) or given another role.
    case TeamInvited = 'team_invited';
    case TeamJoined = 'team_joined';
    case TeamLeft = 'team_left';
    case TeamRemoved = 'team_removed';
    case TeamRoleChanged = 'team_role_changed';

    // A business's plan (K-6-09): the launch offer given, a plan booked, the plans ending soon.
    case BusinessPlanOffer = 'business_plan_offer';
    case BusinessPlanBooked = 'business_plan_booked';
    case BusinessPlanEnding = 'business_plan_ending';
    // Free boosts given to the member (K-6-10): the launch credits, or staff's.
    case CreditsGiven = 'credits_given';
    // The fair-delivery rule (K-6-08): a boost got its time back, or what was paid for it came back.
    case BoostRerun = 'boost_rerun';
    case BoostRefunded = 'boost_refunded';

    // Messages (K-4-01): a message still unread some minutes after it came, once per conversation.
    case MessageReceived = 'message_received';
    // A business's lead inbox (K-5-04): a buyer has waited too long for the team's answer, once per wait.
    // A message notice [A]: the member's choices for messages decide its email and push.
    case LeadUnanswered = 'lead_unanswered';

    // Saved searches (K-4-12): the daily digest of new ads, under "Alerts" (09 §5.7).
    case SearchAlert = 'search_alert';
    // A saved ad costs less than the member knew (K-5-16), under "Alerts" too.
    case PriceDropped = 'price_dropped';

    // Reports (K-4-08): the acknowledgement, and whether action was taken (never what).
    case ReportReceived = 'report_received';
    case ReportActioned = 'report_actioned';
    case ReportDismissed = 'report_dismissed';

    // A review of the member's ad went on the site (K-5-09).
    case ReviewReceived = 'review_received';

    /** The kind of notice: the centre's filter, and what the member chooses channels for (K-4-14). */
    public function kind(): NoticeKind
    {
        return NoticeKind::from($this->group());
    }

    /** @return 'ads'|'messages'|'alerts'|'account' */
    public function group(): string
    {
        return match (true) {
            str_starts_with($this->value, 'ad_') || $this === self::AppealUpheld || $this === self::ReviewReceived => 'ads',
            $this === self::MessageReceived, $this === self::LeadUnanswered => 'messages',
            $this === self::SearchAlert, $this === self::PriceDropped => 'alerts',
            default => 'account',
        };
    }

    /**
     * Pushed to the member's devices with alerts on (K-4-13; 10 §12: messages, alerts, ad status):
     * all but the acknowledgement of a report they have just sent on the site.
     */
    public function pushed(): bool
    {
        return $this !== self::ReportReceived;
    }

    /** Told by SMS too: the member cannot sign in to read it, or can again (NTF-04 "critical account notices"). */
    public function critical(): bool
    {
        return in_array($this, [self::AccountSuspended, self::AccountBanned, self::AccountRestored], true);
    }
}
