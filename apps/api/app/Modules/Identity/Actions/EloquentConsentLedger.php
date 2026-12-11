<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\ConsentLedger;
use App\Modules\Identity\Contracts\ConsentPurpose;
use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\LegalDocument;
use App\Modules\Identity\Models\User;
use App\Shared\Http\ApiException;
use App\Shared\Messaging\Channel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The consent ledger (ACC-06, 11 §3, 06 §9): proof of what each member accepted or withdrew.
 *
 *   - Terms of use and privacy notice: accepted per published version. When a new version is
 *     published, the member is asked again ("pending") before they post or chat.
 *   - The age declaration (18 or older) is given with the first acceptance of the terms.
 *   - Marketing, per channel: off until the member turns it on, and read at send time (BR10).
 *
 * Rows are only ever added; the current state of a purpose is its newest row.
 */
final class EloquentConsentLedger implements ConsentLedger
{
    public function granted(int $userId, ConsentPurpose $purpose): bool
    {
        return $this->latest($userId, $purpose)->granted ?? false;
    }

    public function marketingAllowed(int $userId, Channel $channel): bool
    {
        return $this->granted($userId, ConsentPurpose::marketing($channel));
    }

    public function acceptedCurrentDocuments(int $userId): bool
    {
        return $this->pending($userId) === [];
    }

    /**
     * Documents with a published version this member has not accepted yet.
     *
     * @return list<LegalDocumentKind>
     */
    public function pending(int $userId): array
    {
        $pending = [];
        foreach (LegalDocumentKind::cases() as $kind) {
            $current = LegalDocument::current($kind);
            if ($current === null) {
                continue;
            }
            $latest = $this->latest($userId, $kind->purpose());
            if ($latest === null || ! $latest->granted || $latest->document_id !== $current->id) {
                $pending[] = $kind;
            }
        }

        return $pending;
    }

    /**
     * Accepts the pending documents, at the versions the member was shown.
     *
     * @param  array<string, int>  $versions  kind => version, as shown to the member
     *
     * @throws ApiException document_changed (409) when a newer version was published meanwhile
     * @throws ValidationException when the age declaration is missing
     */
    public function accept(User $user, array $versions, bool $ageConfirmed, Request $request): void
    {
        $pending = $this->pending($user->id);
        $documents = [];
        foreach ($pending as $kind) {
            $current = LegalDocument::current($kind);
            if ($current === null || ($versions[$kind->value] ?? null) !== $current->version) {
                throw new ApiException('document_changed', 'identity::errors.document_changed', 409);
            }
            $documents[] = $current;
        }

        $needsAge = in_array(LegalDocumentKind::Terms, $pending, true) && ! $this->granted($user->id, ConsentPurpose::Age);
        if ($needsAge && ! $ageConfirmed) {
            throw ValidationException::withMessages(['age_confirmed' => __('identity::errors.age_required')]);
        }

        DB::transaction(function () use ($user, $documents, $needsAge, $request): void {
            foreach ($documents as $document) {
                $this->write($user, $document->kind->purpose(), true, $request, $document->id);
            }
            if ($needsAge) {
                $this->write($user, ConsentPurpose::Age, true, $request);
            }
        });
    }

    /** Turns marketing on a channel on or off. Nothing is written when nothing changes. */
    public function setMarketing(User $user, Channel $channel, bool $granted, Request $request): void
    {
        if ($this->marketingAllowed($user->id, $channel) !== $granted) {
            $this->write($user, ConsentPurpose::marketing($channel), $granted, $request);
        }
    }

    /**
     * The member's documents and their accepted versions, for the account page.
     *
     * @return list<array{kind: LegalDocumentKind, current: LegalDocument, accepted: Consent|null}>
     */
    public function documents(int $userId): array
    {
        $rows = [];
        foreach (LegalDocumentKind::cases() as $kind) {
            $current = LegalDocument::current($kind);
            if ($current === null) {
                continue;
            }
            $accepted = Consent::query()->with('document')
                ->where('user_id', $userId)->where('purpose', $kind->purpose()->value)->where('granted', true)
                ->orderByDesc('id')->first();
            $rows[] = ['kind' => $kind, 'current' => $current, 'accepted' => $accepted];
        }

        return $rows;
    }

    private function latest(int $userId, ConsentPurpose $purpose): ?Consent
    {
        return Consent::query()->where('user_id', $userId)->where('purpose', $purpose->value)->orderByDesc('id')->first();
    }

    private function write(User $user, ConsentPurpose $purpose, bool $granted, Request $request, ?int $documentId = null): void
    {
        Consent::query()->create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'document_id' => $documentId,
            'granted' => $granted,
            'channel' => $request->hasSession() ? 'web' : 'app',
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
