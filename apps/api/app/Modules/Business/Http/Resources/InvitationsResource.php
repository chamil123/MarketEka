<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The invitations to businesses' teams waiting for a member (K-5-02), worded in the request's
 * language.
 */
final class InvitationsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{invitations: list<array<string, mixed>>, can_accept: bool} $waiting */
        $waiting = $this->resource;

        return [
            /** @var list<array{id: string, business: string, shop: string|null, role: 'manager'|'agent', role_label: string, role_help: string, phone: string, sent_at: string, expires_at: string}> The newest first. `business` is its name as staff verified it, `shop` its shop page's id (/shop/{id}), `phone` which of the member's numbers it was sent to, masked. */
            'invitations' => $waiting['invitations'],
            // False while the member owns a business or works for one: they leave it before accepting another.
            'can_accept' => (bool) $waiting['can_accept'],
        ];
    }
}
