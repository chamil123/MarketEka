<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\EloquentConsentLedger;
use App\Modules\Identity\Contracts\ConsentPurpose;
use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Models\User;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ConsentsController
{
    public function __construct(private readonly EloquentConsentLedger $ledger) {}

    /**
     * The member's consents (ACC-06): the terms of use and privacy notice they accepted, what is
     * waiting for their acceptance, and their marketing choices per channel (off unless turned on).
     */
    public function show(Request $request): JsonResponse
    {
        return $this->state($this->user($request));
    }

    /**
     * Accepts the pending documents, at the versions the member read. The first acceptance of the
     * terms comes with the declaration that the member is 18 or older.
     *
     * @throws ApiException document_changed (409): a newer version was published; show it and ask again
     * @throws ValidationException age_confirmed
     */
    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            // The version of each document the member was shown: {"terms": 2, "privacy": 1}.
            'versions' => ['present', 'array:terms,privacy'],
            'versions.terms' => ['sometimes', 'integer', 'min:1'],
            'versions.privacy' => ['sometimes', 'integer', 'min:1'],
            // "I am 18 or older": needed with the first acceptance of the terms.
            'age_confirmed' => ['sometimes', 'boolean'],
        ]);
        $user = $this->user($request);

        /** @var array<string, int> $versions */
        $versions = array_map('intval', array_intersect_key((array) $data['versions'], array_flip(LegalDocumentKind::values())));
        $this->ledger->accept($user, $versions, (bool) ($data['age_confirmed'] ?? false), $request);

        return $this->state($user);
    }

    /**
     * Turns marketing messages on a channel on or off (BR10). Transactional messages (codes,
     * replies to their ads) are not affected.
     */
    public function marketing(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::enum(Channel::class)],
            'granted' => ['required', 'boolean'],
        ]);
        $user = $this->user($request);
        $this->ledger->setMarketing($user, Channel::from((string) $data['channel']), (bool) $data['granted'], $request);

        return $this->state($user);
    }

    private function state(User $user): JsonResponse
    {
        $locale = Locale::current();
        $documents = [];
        foreach ($this->ledger->documents($user->id) as $row) {
            $current = $row['current'];
            $accepted = $row['accepted'];
            $summary = $current->text('summary', $locale);
            $documents[] = [
                'kind' => $current->kind,
                // The version in force, which the member is asked to accept.
                'version' => (int) $current->version,
                'title' => (string) $current->text('title', $locale),
                // What changed since the previous version; null for a first version.
                'summary' => $summary === null ? null : (string) $summary,
                'published_at' => $current->published_at?->toIso8601ZuluString(),
                // The version the member last accepted, and when; null if never.
                'accepted_version' => $accepted?->document === null ? null : (int) $accepted->document->version,
                'accepted_at' => $accepted?->created_at->toIso8601ZuluString(),
            ];
        }

        return response()->json([
            'data' => [
                // Documents waiting for acceptance before the member posts or chats.
                'pending' => $this->ledger->pending($user->id),
                'documents' => $documents,
                // Marketing per channel: true only after the member turned it on.
                'marketing' => [
                    'whatsapp' => $this->ledger->marketingAllowed($user->id, Channel::WhatsApp),
                    'sms' => $this->ledger->marketingAllowed($user->id, Channel::Sms),
                    'email' => $this->ledger->marketingAllowed($user->id, Channel::Email),
                    // On the member's devices with alerts on (K-4-14).
                    'push' => $this->ledger->marketingAllowed($user->id, Channel::Push),
                ],
                // The member declared they are 18 or older.
                'age_confirmed' => $this->ledger->granted($user->id, ConsentPurpose::Age),
            ],
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
