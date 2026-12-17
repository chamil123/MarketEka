<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Contracts\VerificationData;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\Verifications;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's identity check (K-5-10): the latest paper sent and staff's decision, and what the
 * form offers, worded in the request's language. Never the name, the number or the photos.
 */
final class IdentityCheckResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VerificationData|null $check */
        $check = $this->resource;
        $locale = Locale::current();
        $status = $check?->status;

        return [
            // Staff checked the member's identity: their ads, profile and chats say "ID checked".
            'checked' => $status === VerificationStatus::Approved,
            /** @var array{status: 'pending'|'approved'|'rejected'|'revoked'|'withdrawn', document: string, document_label: string, photos: int, sent_at: string, decided_at: string|null, reason: array{code: string, label: string, help: string}|null, note: string|null}|null The latest paper sent and staff's decision; `reason` and `note` with a refusal. Null until one is sent. */
            'check' => $check === null ? null : [
                'status' => $check->status->value,
                'document' => $check->document->value,
                'document_label' => $check->document->label($locale),
                'photos' => count($check->documents),
                'sent_at' => $check->submittedAt->toIso8601ZuluString(),
                'decided_at' => $check->reviewedAt?->toIso8601ZuluString(),
                'reason' => $check->reason === null ? null : [
                    'code' => $check->reason->value,
                    'label' => $check->reason->label($locale),
                    'help' => $check->reason->help($locale, Verifications::IDENTITY),
                ],
                'note' => $check->note,
            ],
            // The member may send a paper now: none waiting, and not checked already.
            'can_apply' => $status !== VerificationStatus::Pending && $status !== VerificationStatus::Approved,
            /** @var list<array{value: string, label: string}> The papers accepted. */
            'documents' => array_map(static fn (VerificationDocument $document): array => ['value' => $document->value, 'label' => $document->label($locale)], VerificationDocument::forIdentity()),
            // Photos per check, and the size of each in megabytes.
            'max_photos' => (int) config('members.verification.max_documents'),
            'max_mb' => (int) round((int) config('members.verification.max_bytes') / 1_048_576),
        ];
    }
}
