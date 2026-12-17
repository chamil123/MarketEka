<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\ApplyAsBusiness;
use App\Modules\Business\Actions\LeadInbox;
use App\Modules\Business\Actions\TeamSeats;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Http\Resources\BusinessAccountResource;
use App\Modules\Business\Http\Resources\ShopView;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\Verifications;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Media\ImageType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A member's business account (K-5-01, BIZ-01): apply with the business's registration papers;
 * staff check them and a verified business shows a "Verified business" badge on its ads, profile
 * and chats. Only while the `business_accounts` flag is on.
 */
final class BusinessAccountController
{
    public function __construct(
        private readonly Businesses $businesses,
        private readonly Verifications $verifications,
        private readonly Members $members,
        private readonly ShopView $shops,
        private readonly TeamSeats $seats,
        private readonly LeadInbox $leads,
    ) {}

    /**
     * The member's business, where its verification stands, and what the form offers; or the
     * business whose team they work for (K-5-02). For a verified business's team, the lead
     * inbox's overview (K-5-04).
     */
    public function show(Request $request): BusinessAccountResource
    {
        return $this->account(self::member($request));
    }

    /**
     * Applies as a business, or sends new papers after a refusal: multipart, with 1 to
     * `max_photos` photos (JPEG, PNG or WebP) of one registration paper. Staff check them; the
     * photos are cleaned of metadata and deleted 30 days after the decision. 202.
     *
     * @throws ValidationException name, type, registration_no, city_id, document, photos
     * @throws ApiException business_verified (409), verification_pending (409), in_a_team (409: the member works for another business's team; they leave it first)
     * @throws TooManyAttempts business_apply
     */
    public function store(Request $request, ApplyAsBusiness $apply, Places $places): JsonResponse
    {
        $max = max(1, (int) config('members.verification.max_documents'));
        $kilobytes = (int) floor((int) config('members.verification.max_bytes') / 1024);
        $data = $request->validate([
            // The business's name, as its registration paper shows it.
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::enum(BusinessType::class)],
            // The registration number, as its paper shows it.
            'registration_no' => ['required', 'string', 'max:60'],
            // Where it trades: a city's id (GET /api/v1/locations); optional.
            'city_id' => ['sometimes', 'nullable', 'integer'],
            'document' => ['required', Rule::in(VerificationDocument::valuesOf(VerificationDocument::forBusiness()))],
            'photos' => ['required', 'array', 'min:1', "max:{$max}"],
            'photos.*' => ['required', 'file', "max:{$kilobytes}"],
        ]);

        $name = Text::normalize((string) $data['name'], singleLine: true);
        if (Text::length($name) < 2 || Text::length($name) > 120 || preg_match('/\p{L}/u', $name) !== 1) {
            throw ValidationException::withMessages(['name' => __('business::errors.name')]);
        }
        if (preg_match('~https?://|www\.|@~i', $name) === 1) {
            throw ValidationException::withMessages(['name' => __('business::errors.name_link')]);
        }
        $number = strtoupper(Text::normalize((string) $data['registration_no'], singleLine: true));
        if (preg_match('~^[0-9A-Z][0-9A-Z /\-.]{1,38}[0-9A-Z]$~', $number) !== 1) {
            throw ValidationException::withMessages(['registration_no' => __('business::errors.registration_no')]);
        }
        $cityId = isset($data['city_id']) ? (int) $data['city_id'] : null;
        if ($cityId !== null && $places->find($cityId)?->level !== LocationLevel::City) {
            throw ValidationException::withMessages(['city_id' => __('business::errors.city')]);
        }
        $photos = [];
        foreach ((array) $data['photos'] as $index => $file) {
            $bytes = $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';
            if (ImageType::sniff($bytes) === null) {
                throw ValidationException::withMessages(["photos.{$index}" => __('business::errors.photo_type')]);
            }
            $photos[] = $bytes;
        }

        $apply->apply(self::member($request), $name, BusinessType::from((string) $data['type']), $number, $cityId, VerificationDocument::from((string) $data['document']), $photos);

        return $this->account(self::member($request))->response()->setStatusCode(202);
    }

    private function account(int $memberId): BusinessAccountResource
    {
        $business = $this->businesses->ownedBy($memberId);
        $member = $this->members->find($memberId);
        $shop = null;
        // The shop page's details (K-5-03), for a verified business that is open.
        if ($business !== null && $member !== null && $business->verification === 'verified' && $business->status === 'active') {
            $model = Business::query()->with('branches')->findOrFail($business->id);
            $phones = [];
            foreach ($member->verifiedPhones as $id => $e164) {
                $phones[] = ['id' => (int) $id, 'number' => PhoneNumber::parse($e164)?->national() ?? $e164];
            }
            $shop = [
                ...$this->shops->details($model, $member->publicId, Locale::current()),
                'whatsapp_phone_id' => $model->whatsapp_phone_id !== null && array_key_exists($model->whatsapp_phone_id, $member->verifiedPhones) ? $model->whatsapp_phone_id : null,
                'phones' => $phones,
                'path' => '/shop/'.$member->publicId,
                'logo_max_mb' => (int) round((int) config('media.logos.max_bytes') / 1_048_576),
                'about_max' => (int) config('members.shop.about_max'),
                'max_branches' => (int) config('members.shop.max_branches'),
            ];
        }

        // The business whose team the member works for (K-5-02).
        $membership = BusinessMember::query()->where('user_id', $memberId)->where('role', '!=', BusinessMember::OWNER)->first();
        $employer = $membership === null ? null : Business::query()->find($membership->business_id);

        $seat = $this->seats->of($memberId);

        return new BusinessAccountResource([
            'leads' => $seat === null ? null : $this->leads->summary($seat),
            'business' => $business,
            'verification' => $this->verifications->latestFor($memberId),
            'shop' => $shop,
            'membership' => $membership === null || $employer === null ? null : [
                'business' => $employer->name,
                'verified' => $employer->verification_status === 'verified',
                'role' => $membership->role,
                'role_label' => $membership->teamRole()->label(Locale::current()),
            ],
        ]);
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
