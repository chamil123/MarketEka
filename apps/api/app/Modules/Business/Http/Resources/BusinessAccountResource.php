<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Contracts\BusinessData;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\VerificationData;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's business account (K-5-01): their business, where its verification stands, and what
 * the application form offers, worded in the request's language.
 */
final class BusinessAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{business: BusinessData|null, verification: VerificationData|null, shop: array<string, mixed>|null, membership: array{business: string, verified: bool, role: string, role_label: string}|null, leads?: array{today: int, unanswered: int, overdue: int, response_seconds: int|null, unanswered_minutes: int}|null} $account */
        $account = $this->resource;
        $locale = Locale::current();
        $business = $account['business'];
        $verification = $account['verification'];
        $city = $business?->cityId === null ? null : app(Places::class)->find($business->cityId);
        $status = $business->verification ?? 'none';

        return [
            /** @var array{id: string, name: string, type: string, type_label: string, registration_no: string, city: array{id: int, name: string}|null, verification: 'none'|'pending'|'verified'|'rejected'|'revoked', verified_at: string|null}|null The member's business; null until they apply. */
            'business' => $business === null ? null : [
                'id' => $business->publicId,
                'name' => $business->name,
                'type' => $business->type->value,
                'type_label' => $business->type->label($locale),
                'registration_no' => $business->registrationNo,
                'city' => $city === null ? null : ['id' => $city->id, 'name' => $city->name($locale)],
                'verification' => $business->verification,
                'verified_at' => $business->verifiedAt?->toIso8601ZuluString(),
            ],
            /** @var array{status: 'pending'|'approved'|'rejected'|'revoked'|'withdrawn', document: string, document_label: string, photos: int, sent_at: string, decided_at: string|null, reason: array{code: string, label: string, help: string}|null, note: string|null}|null The latest papers sent and staff's decision; `reason` and `note` with a rejection. Null until they apply. */
            'verification' => $verification === null ? null : [
                'status' => $verification->status->value,
                'document' => $verification->document->value,
                'document_label' => $verification->document->label($locale),
                'photos' => count($verification->documents),
                'sent_at' => $verification->submittedAt->toIso8601ZuluString(),
                'decided_at' => $verification->reviewedAt?->toIso8601ZuluString(),
                'reason' => $verification->reason === null ? null : [
                    'code' => $verification->reason->value,
                    'label' => $verification->reason->label($locale),
                    'help' => $verification->reason->help($locale),
                ],
                'note' => $verification->note,
            ],
            /** @var array{about: string|null, about_lang: string|null, logo: array{full: string, thumb: string}|null, hours: array{mon: array{opens: string, closes: string}|null, tue: array{opens: string, closes: string}|null, wed: array{opens: string, closes: string}|null, thu: array{opens: string, closes: string}|null, fri: array{opens: string, closes: string}|null, sat: array{opens: string, closes: string}|null, sun: array{opens: string, closes: string}|null}|null, branches: list<array{name: string, city: array{slug: string, name: string}, district: array{slug: string, name: string}|null, address: string}>, whatsapp_phone_id: int|null, phones: list<array{id: int, number: string}>, path: string, logo_max_mb: int, about_max: int, max_branches: int}|null The shop page (K-5-03) of a verified business that is open: its details, the owner's verified numbers that may take WhatsApp chats, and its address on the website. */
            'shop' => $account['shop'] ?? null,
            /** @var array{business: string, verified: bool, role: 'manager'|'agent', role_label: string}|null The business whose team the member works for (K-5-02): its name, whether it is verified, and their role. Null: none. */
            'membership' => $account['membership'] ?? null,
            /** @var array{today: int, unanswered: int, overdue: int, response_seconds: int|null, unanswered_minutes: int}|null The lead inbox's overview (K-5-04), for the team of a verified, open business (the owner included): leads since midnight, those waiting for an answer, those waiting over `unanswered_minutes`, and the typical seconds to a first answer (null until enough were answered). Null for anyone else. */
            'leads' => $account['leads'] ?? null,
            // The member may send papers now: not verified, none waiting, and in no other business's team.
            'can_apply' => $status !== 'verified' && $status !== 'pending' && ($account['membership'] ?? null) === null,
            /** @var list<array{value: string, label: string}> The kinds of business the form offers. */
            'types' => array_map(static fn (BusinessType $type): array => ['value' => $type->value, 'label' => $type->label($locale)], BusinessType::cases()),
            /** @var list<array{value: string, label: string}> The papers accepted. */
            'documents' => array_map(static fn (VerificationDocument $document): array => ['value' => $document->value, 'label' => $document->label($locale)], VerificationDocument::forBusiness()),
            // Photos per application, and the size of each in megabytes.
            'max_photos' => (int) config('members.verification.max_documents'),
            'max_mb' => (int) round((int) config('members.verification.max_bytes') / 1_048_576),
        ];
    }
}
