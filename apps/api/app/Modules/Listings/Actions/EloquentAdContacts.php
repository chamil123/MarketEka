<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdContact;
use App\Modules\Listings\Contracts\AdContacts;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;

final class EloquentAdContacts implements AdContacts
{
    public function __construct(private readonly Members $members) {}

    public function of(string $publicId): ?AdContact
    {
        // Live and not held (a suspended or banned seller's numbers are not shown, K-2-21).
        $listing = Listing::query()->where('public_id', $publicId)->where('status', ListingStatus::Live->value)->whereNull('held_at')->first();
        if ($listing === null) {
            return null;
        }
        // Only numbers the seller still holds, verified (BR5): one released since posting is not shown.
        $verified = $this->members->find($listing->user_id)->verifiedPhones ?? [];
        $phones = [];
        foreach ($listing->contact_phone_ids as $id) {
            if (isset($verified[(int) $id])) {
                $phones[] = $verified[(int) $id];
            }
        }

        return new AdContact($listing->id, $listing->public_id, $listing->user_id, $phones, $listing->allow_whatsapp && $phones !== [], $listing->title);
    }
}
