<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\VerificationData;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\VerificationRejection;
use App\Modules\Identity\Contracts\Verifications;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Identity\Jobs\CleanVerificationDocuments;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserVerification;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class EloquentVerifications implements Verifications
{
    public function __construct(
        private AuditLog $audit,
        private VerificationFiles $files,
    ) {}

    public function submitBusiness(int $memberId, int $businessId, string $name, VerificationDocument $document, ?string $numberEnd, array $photos): VerificationData
    {
        $verification = DB::transaction(function () use ($memberId, $businessId, $name, $document, $numberEnd, $photos): UserVerification {
            // One waits at a time; the lock keeps two quick submissions from both passing.
            User::query()->whereKey($memberId)->lockForUpdate()->first();
            if (self::business($memberId)->where('status', VerificationStatus::Pending->value)->exists()) {
                throw new ApiException('verification_pending', 'identity::errors.verification_pending', 409);
            }
            $verification = UserVerification::query()->create([
                'user_id' => $memberId,
                'type' => UserVerification::BUSINESS,
                'business_id' => $businessId,
                'subject_name' => $name,
                'document_type' => $document,
                'document_last4' => $numberEnd,
                'documents' => array_map(static fn (): array => ['key' => '', 'state' => 'processing'], $photos),
                'status' => VerificationStatus::Pending,
            ]);
            $this->audit->record('identity.verification.submitted', 'verification', $verification->id, after: [
                'name' => $name, 'document' => $document->value, 'photos' => count($photos),
            ], actor: Actor::user($memberId));

            return $verification;
        });

        foreach ($photos as $index => $bytes) {
            $this->files->disk()->put($this->files->incomingKey($verification, $index), $bytes);
        }
        CleanVerificationDocuments::dispatch($verification->id)->onConnection(config('media.queue'))->afterCommit();

        return self::data($verification->refresh());
    }

    public function latestFor(int $memberId): ?VerificationData
    {
        $verification = self::business($memberId)->orderByDesc('id')->first();

        return $verification === null ? null : self::data($verification);
    }

    public function find(string $publicId): ?VerificationData
    {
        $verification = UserVerification::query()->where('public_id', $publicId)->first();

        return $verification === null ? null : self::data($verification);
    }

    /** @return TableResult<VerificationData> */
    public function list(TableQuery $query): TableResult
    {
        $status = VerificationStatus::tryFrom((string) $query->filter('status')) ?? VerificationStatus::Pending;
        $rows = UserVerification::query()->where('type', UserVerification::BUSINESS)->where('status', $status->value);
        $query->applySearch($rows, ['subject_name']);
        $query->applySort($rows, ['submitted_at' => 'created_at', 'reviewed_at' => 'reviewed_at']);

        return $query->paginate($rows, static fn (UserVerification $verification): VerificationData => self::data($verification));
    }

    public function waiting(): int
    {
        return UserVerification::query()->where('type', UserVerification::BUSINESS)->where('status', VerificationStatus::Pending->value)->count();
    }

    public function document(string $publicId, int $index): ?string
    {
        $verification = UserVerification::query()->where('public_id', $publicId)->first();
        $document = $verification?->documents[$index] ?? null;
        if ($verification === null || $document === null || $document['state'] !== 'ready' || $verification->documents_deleted_at !== null) {
            return null;
        }
        $disk = $this->files->disk();

        return $disk->exists($document['key']) ? (string) $disk->get($document['key']) : null;
    }

    public function viewed(string $publicId, int $staffId): void
    {
        $verification = UserVerification::query()->where('public_id', $publicId)->first();
        if ($verification !== null) {
            $this->audit->record('identity.verification.viewed', 'verification', $verification->id, after: ['member' => $verification->user_id], actor: Actor::staff($staffId));
        }
    }

    public function approve(string $publicId, int $staffId, ?string $note): VerificationData
    {
        return $this->decide($publicId, $staffId, VerificationStatus::Approved, null, self::note($note));
    }

    public function reject(string $publicId, int $staffId, VerificationRejection $reason, ?string $note): VerificationData
    {
        return $this->decide($publicId, $staffId, VerificationStatus::Rejected, $reason, self::note($note));
    }

    public function revoke(string $publicId, int $staffId, string $reason): VerificationData
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('identity::errors.reason_required')]);
        }

        return DB::transaction(function () use ($publicId, $staffId, $reason): VerificationData {
            $verification = UserVerification::query()->where('public_id', $publicId)->lockForUpdate()->first()
                ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if ($verification->status !== VerificationStatus::Approved) {
                throw new ApiException('verification_not_approved', 'identity::errors.verification_not_approved', 409);
            }
            $verification->forceFill(['status' => VerificationStatus::Revoked, 'reviewed_by' => $staffId, 'reviewed_at' => now()])->save();
            $this->audit->record('identity.verification.revoked', 'verification', $verification->id, before: ['status' => 'approved'], after: [
                'status' => 'revoked', 'member' => $verification->user_id, 'name' => $verification->subject_name,
            ], reason: $reason, actor: Actor::staff($staffId));
            event(new BusinessVerificationChanged($verification->user_id, $verification->business_id, $verification->public_id, VerificationStatus::Revoked, $verification->subject_name));

            return self::data($verification);
        });
    }

    private function decide(string $publicId, int $staffId, VerificationStatus $status, ?VerificationRejection $reason, ?string $note): VerificationData
    {
        return DB::transaction(function () use ($publicId, $staffId, $status, $reason, $note): VerificationData {
            $verification = UserVerification::query()->where('public_id', $publicId)->lockForUpdate()->first()
                ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if ($verification->status !== VerificationStatus::Pending) {
                throw new ApiException('verification_decided', 'identity::errors.verification_decided', 409);
            }
            $verification->forceFill([
                'status' => $status,
                'rejection_reason' => $reason,
                'note' => $note,
                'reviewed_by' => $staffId,
                'reviewed_at' => now(),
            ])->save();

            // A verified business sells as a trader (07 §2.5): its new ads say so.
            if ($status === VerificationStatus::Approved) {
                User::query()->whereKey($verification->user_id)->update(['kind' => MemberKind::Trader->value]);
            }

            $this->audit->record("identity.verification.{$status->value}", 'verification', $verification->id, before: ['status' => 'pending'], after: array_filter([
                'status' => $status->value,
                'member' => $verification->user_id,
                'name' => $verification->subject_name,
                'document' => $verification->document_type->value,
                'reason' => $reason?->value,
            ], static fn (mixed $value): bool => $value !== null), reason: $note, actor: Actor::staff($staffId));
            event(new BusinessVerificationChanged($verification->user_id, $verification->business_id, $verification->public_id, $status, $verification->subject_name));

            return self::data($verification);
        });
    }

    /** @return Builder<UserVerification> */
    private static function business(int $memberId): Builder
    {
        return UserVerification::query()->where('user_id', $memberId)->where('type', UserVerification::BUSINESS);
    }

    private static function note(?string $note): ?string
    {
        $note = Text::normalize((string) $note);

        return $note === '' ? null : Text::truncate($note, 1000);
    }

    public static function data(UserVerification $verification): VerificationData
    {
        return new VerificationData(
            id: $verification->id,
            publicId: $verification->public_id,
            memberId: $verification->user_id,
            businessId: $verification->business_id,
            name: $verification->subject_name,
            document: $verification->document_type,
            numberEnd: $verification->document_last4,
            status: $verification->status,
            reason: $verification->rejection_reason,
            note: $verification->note,
            documents: array_map(static fn (array $document): string => $document['state'], $verification->documents),
            reviewedBy: $verification->reviewed_by,
            reviewedAt: $verification->reviewed_at,
            submittedAt: $verification->created_at,
            documentsDeletedAt: $verification->documents_deleted_at,
        );
    }
}
