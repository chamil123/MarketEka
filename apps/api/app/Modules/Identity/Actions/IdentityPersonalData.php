<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\ConsentPurpose;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\MemberReplyStat;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Identity\Models\UserProfile;
use App\Modules\Identity\Models\UserVerification;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\Retention;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The account's part of a member's data (K-4-18; 11 §3).
 *
 * Closing: the account is marked closed (it cannot sign in), every device is signed out, and
 * marketing is turned off in the consent ledger. A banned account's numbers go on the blocked
 * list as keyed hashes, so erasing the account does not free them.
 *
 * A business's papers (K-5-01): the copy lists what was sent and decided, not the photos, which
 * are deleted 30 days after the decision. Closing ends a verification still waiting and deletes
 * every photo; erasing deletes the verifications.
 *
 * Erasing: the name, email and numbers go, with the profile, sign-in methods, devices and reply
 * figures. The row and its id stay, anonymised, so that ads' history, reports and decisions stay
 * consistent (11 §3). The consent ledger stays, as proof of what was agreed (11 §3 "life of the
 * account plus 6 years").
 */
final readonly class IdentityPersonalData implements PersonalData
{
    public function __construct(
        private MemberSessions $sessions,
        private Places $places,
        private VerificationFiles $files,
    ) {}

    public function name(): string
    {
        return 'identity';
    }

    public function export(int $memberId): array
    {
        $user = User::query()->with('profile')->find($memberId);
        if ($user === null) {
            return [];
        }
        $district = $user->profile?->district_id === null ? null : $this->places->find($user->profile->district_id);

        return [
            'account' => [
                'id' => $user->public_id,
                'name' => $user->display_name,
                'email' => $user->email,
                'email_verified_at' => self::time($user->email_verified_at),
                'kind' => $user->kind->value,
                'language' => $user->locale->value,
                'district' => $district?->name(Locale::English),
                'status' => $user->status->value,
                'member_since' => self::time($user->created_at),
                'last_seen_at' => self::time($user->last_seen_at),
            ],
            'phone_numbers' => UserPhone::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (UserPhone $phone): array => [
                'number' => $phone->e164,
                'primary' => $phone->is_primary,
                'verified_at' => self::time($phone->verified_at),
                'verified_by' => $phone->verified_via,
                'released_at' => self::time($phone->released_at),
            ])->all(),
            // The ways they sign in (K-1-12): a number, an address, or a Google account (its id).
            'sign_in' => UserIdentity::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (UserIdentity $identity): array => [
                'by' => $identity->provider,
                'id' => $identity->provider_uid,
                'last_used_at' => self::time($identity->last_used_at),
            ])->all(),
            'agreements' => Consent::query()->with('document')->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (Consent $consent): array => [
                'purpose' => $consent->purpose->value,
                'version' => $consent->document?->version,
                'granted' => $consent->granted,
                'from' => $consent->channel,
                'address' => $consent->ip,
                'at' => self::time($consent->created_at),
            ])->all(),
            'devices' => MemberSession::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (MemberSession $session): array => [
                'device' => $session->device_label,
                'kind' => $session->kind->value,
                'address' => $session->ip,
                'browser' => $session->user_agent,
                'signed_in_at' => self::time($session->created_at),
                'last_active_at' => self::time($session->last_active_at),
                'signed_out_at' => self::time($session->revoked_at),
            ])->all(),
            // A business's papers or an identity paper (K-5-10) and the decision (K-5-01); the photos are not in the copy.
            'verifications' => UserVerification::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (UserVerification $verification): array => [
                'id' => $verification->public_id,
                'type' => $verification->type,
                'name' => $verification->subject_name,
                'document' => $verification->document_type->value,
                'number_ends_with' => $verification->document_last4,
                'photos' => count($verification->documents),
                'status' => $verification->status->value,
                'reason' => $verification->rejection_reason?->value,
                'note' => $verification->note,
                'sent_at' => self::time($verification->created_at),
                'decided_at' => self::time($verification->reviewed_at),
                'photos_deleted_at' => self::time($verification->documents_deleted_at),
            ])->all(),
        ];
    }

    public function close(int $memberId): void
    {
        $user = User::query()->find($memberId);
        if ($user === null) {
            return;
        }
        if ($user->status === MemberStatus::Banned) {
            $until = Retention::until('banned_numbers');
            // Its numbers, and its email address (K-1-12): neither opens a new account until then.
            $blocked = UserPhone::query()->where('user_id', $memberId)->pluck('e164')->map(static fn (mixed $e164): string => (string) $e164)->all();
            if ($user->email !== null) {
                $blocked[] = $user->email;
            }
            foreach ($blocked as $destination) {
                BlockedNumber::query()->upsert([['hash' => BlockedNumber::hashOf($destination), 'until' => $until, 'created_at' => now()]], ['hash'], ['until']);
            }
        }

        $user->forceFill(['status' => MemberStatus::Deleted])->save();
        $this->sessions->endAll($user);

        // A verification still waiting ends; no photo of the papers is kept (K-5-01).
        foreach (UserVerification::query()->where('user_id', $memberId)->get() as $verification) {
            $this->files->deleteAll($verification);
            $verification->forceFill([
                'status' => $verification->status === VerificationStatus::Pending ? VerificationStatus::Withdrawn : $verification->status,
                'documents' => [],
                'documents_deleted_at' => $verification->documents_deleted_at ?? now(),
            ])->save();
        }

        // Marketing stops with the account (BR10): a "no" in the ledger for each purpose said yes to.
        foreach (ConsentPurpose::cases() as $purpose) {
            if (! $purpose->isMarketing()) {
                continue;
            }
            $latest = Consent::query()->where('user_id', $memberId)->where('purpose', $purpose->value)->orderByDesc('id')->first();
            if ($latest?->granted === true) {
                Consent::query()->create(['user_id' => $memberId, 'purpose' => $purpose, 'granted' => false, 'channel' => 'system', 'ip' => null, 'created_at' => now()]);
            }
        }
    }

    public function erase(int $memberId): int
    {
        $user = User::query()->withTrashed()->find($memberId);
        if ($user === null) {
            return 0;
        }

        $rows = UserProfile::query()->where('user_id', $memberId)->delete()
            + UserIdentity::query()->where('user_id', $memberId)->delete()
            + MemberSession::query()->where('user_id', $memberId)->delete()
            + PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $memberId)->delete()
            + MemberReplyStat::query()->where('user_id', $memberId)->delete();

        foreach (UserVerification::query()->where('user_id', $memberId)->get() as $verification) {
            $this->files->deleteAll($verification);
            $verification->delete();
            $rows++;
        }

        // The primary number is pointed at from the row: let go of it first.
        $user->forceFill([
            'display_name' => null,
            'display_name_script' => null,
            'email' => null,
            'email_verified_at' => null,
            'primary_phone_id' => null,
            'posting_blocked_until' => null,
            'last_seen_at' => null,
        ])->save();

        return $rows + UserPhone::query()->where('user_id', $memberId)->delete() + 1;
    }

    private static function time(?CarbonImmutable $time): ?string
    {
        return $time?->toIso8601ZuluString();
    }
}
