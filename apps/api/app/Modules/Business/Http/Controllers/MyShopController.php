<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\ShopProfile;
use App\Shared\Http\ApiException;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Media\ImageType;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * The owner's side of their shop page (K-5-03): its details and its logo. For a verified business
 * that is open. The account (GET /api/v1/me/business) shows them back under `shop`.
 */
final class MyShopController
{
    public function __construct(private readonly ShopProfile $shop) {}

    /**
     * Saves the shop's details, all at once: what it says about itself (no phone numbers, email or
     * web addresses), its opening hours (each day "08:30" to "17:30", or null when closed; `hours`
     * null when not given), its branches (in order), and which of the owner's verified numbers
     * takes WhatsApp chats (null: none). 204.
     *
     * @throws ValidationException about, hours.<day>, branches.<n>.name, branches.<n>.city, branches.<n>.address, whatsapp_phone_id
     * @throws ApiException shop_not_open (409)
     * @throws TooManyAttempts shop_update
     */
    public function update(Request $request): Response
    {
        $data = $request->validate([
            'about' => ['present', 'nullable', 'string', 'max:5000'],
            // Each day {opens, closes} ("08:30", "17:30"; closes may be "24:00"); a day left out or null is closed. Null, or no day open: no hours shown.
            'hours' => ['present', 'nullable', 'array:'.implode(',', ShopProfile::DAYS)],
            'hours.mon' => ['nullable', 'array:opens,closes'],
            'hours.mon.opens' => ['required_with:hours.mon', 'string', 'max:5'],
            'hours.mon.closes' => ['required_with:hours.mon', 'string', 'max:5'],
            'hours.tue' => ['nullable', 'array:opens,closes'],
            'hours.tue.opens' => ['required_with:hours.tue', 'string', 'max:5'],
            'hours.tue.closes' => ['required_with:hours.tue', 'string', 'max:5'],
            'hours.wed' => ['nullable', 'array:opens,closes'],
            'hours.wed.opens' => ['required_with:hours.wed', 'string', 'max:5'],
            'hours.wed.closes' => ['required_with:hours.wed', 'string', 'max:5'],
            'hours.thu' => ['nullable', 'array:opens,closes'],
            'hours.thu.opens' => ['required_with:hours.thu', 'string', 'max:5'],
            'hours.thu.closes' => ['required_with:hours.thu', 'string', 'max:5'],
            'hours.fri' => ['nullable', 'array:opens,closes'],
            'hours.fri.opens' => ['required_with:hours.fri', 'string', 'max:5'],
            'hours.fri.closes' => ['required_with:hours.fri', 'string', 'max:5'],
            'hours.sat' => ['nullable', 'array:opens,closes'],
            'hours.sat.opens' => ['required_with:hours.sat', 'string', 'max:5'],
            'hours.sat.closes' => ['required_with:hours.sat', 'string', 'max:5'],
            'hours.sun' => ['nullable', 'array:opens,closes'],
            'hours.sun.opens' => ['required_with:hours.sun', 'string', 'max:5'],
            'hours.sun.closes' => ['required_with:hours.sun', 'string', 'max:5'],
            'branches' => ['present', 'list', 'max:50'],
            'branches.*' => ['array:name,district,city,address'],
            'branches.*.name' => ['required', 'string', 'max:200'],
            // A district's slug and the slug of a town in it (GET /api/v1/locations?parent=), as in posting.
            'branches.*.district' => ['required', 'string', 'max:80'],
            'branches.*.city' => ['required', 'string', 'max:80'],
            'branches.*.address' => ['required', 'string', 'max:400'],
            // The id of one of the owner's verified numbers (GET /api/v1/me/business `shop.phones`).
            'whatsapp_phone_id' => ['present', 'nullable', 'integer'],
        ]);
        /** @var array{about?: string|null, hours?: array<string, mixed>|null, branches?: list<array<string, mixed>>, whatsapp_phone_id?: int|null} $data */
        $this->shop->update((int) $request->user()?->getAuthIdentifier(), $data);

        return response()->noContent();
    }

    /**
     * Sends a new logo: multipart `logo`, a JPEG, PNG or WebP of at most `logo_max_mb` megabytes.
     * A worker cleans it of metadata and makes it 512 px; until then the shop keeps the logo it had. 202.
     *
     * @throws ValidationException logo
     * @throws ApiException shop_not_open (409)
     * @throws TooManyAttempts shop_update
     */
    public function logo(Request $request): Response
    {
        $kilobytes = (int) floor((int) config('media.logos.max_bytes') / 1024);
        $data = $request->validate(['logo' => ['required', 'file', "max:{$kilobytes}"]]);
        $file = $data['logo'];
        $bytes = $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';
        if (ImageType::sniff($bytes) === null) {
            throw ValidationException::withMessages(['logo' => __('business::errors.logo_type')]);
        }
        $this->shop->setLogo((int) $request->user()?->getAuthIdentifier(), $bytes);

        return response()->noContent(202);
    }

    /**
     * Takes the logo off the shop page. 204.
     *
     * @throws ApiException shop_not_open (409)
     */
    public function removeLogo(Request $request): Response
    {
        $this->shop->removeLogo((int) $request->user()?->getAuthIdentifier());

        return response()->noContent();
    }
}
