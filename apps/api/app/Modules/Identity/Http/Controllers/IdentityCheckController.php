<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\Verifications;
use App\Modules\Identity\Http\Resources\IdentityCheckResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Media\ImageType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A member's optional identity check (K-5-10, ACC-08): they send a photo of their national
 * identity card, passport or driving licence; staff check it, and their ads, profile and chats
 * say "ID checked". It says what was checked, never that the member is safe (05 §E). Nobody has
 * to do it, and nothing else depends on it [A]. Only while `identity_verification` is on.
 */
final class IdentityCheckController
{
    public function __construct(private readonly Verifications $verifications) {}

    /** Where the member's identity check stands, and what the form offers. */
    public function show(Request $request): IdentityCheckResource
    {
        return new IdentityCheckResource($this->verifications->latestFor(self::member($request), Verifications::IDENTITY));
    }

    /**
     * Sends an identity paper to be checked, or a new one after a refusal: multipart, with 1 to
     * `max_photos` photos (JPEG, PNG or WebP). The photos are cleaned of metadata, seen by staff
     * only, and deleted 30 days after the decision; of the number, only the last four characters
     * are kept. 202.
     *
     * @throws ValidationException name, document, number, photos
     * @throws ApiException verification_pending (409), identity_verified (409)
     * @throws TooManyAttempts identity_apply
     */
    public function store(Request $request): JsonResponse
    {
        $max = max(1, (int) config('members.verification.max_documents'));
        $kilobytes = (int) floor((int) config('members.verification.max_bytes') / 1024);
        $data = $request->validate([
            // The member's name, as the paper shows it. Staff compare it; it is never shown to others.
            'name' => ['required', 'string', 'max:200'],
            'document' => ['required', Rule::in(VerificationDocument::valuesOf(VerificationDocument::forIdentity()))],
            // The paper's number, as it shows it. Only its last four characters are kept.
            'number' => ['required', 'string', 'max:40'],
            'photos' => ['required', 'array', 'min:1', "max:{$max}"],
            'photos.*' => ['required', 'file', "max:{$kilobytes}"],
        ]);
        $name = Text::normalize((string) $data['name'], singleLine: true);
        if (Text::length($name) < 2 || Text::length($name) > 120 || preg_match('/\p{L}/u', $name) !== 1 || preg_match('~https?://|www\.|@~i', $name) === 1) {
            throw ValidationException::withMessages(['name' => __('identity::errors.identity_name')]);
        }
        $number = strtoupper((string) preg_replace('/[\s\-]/', '', (string) $data['number']));
        if (preg_match('/^[0-9A-Z]{5,20}$/', $number) !== 1) {
            throw ValidationException::withMessages(['number' => __('identity::errors.identity_number')]);
        }
        $photos = [];
        foreach ((array) $data['photos'] as $index => $file) {
            $bytes = $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';
            if (ImageType::sniff($bytes) === null) {
                throw ValidationException::withMessages(["photos.{$index}" => __('identity::errors.identity_photo')]);
            }
            $photos[] = $bytes;
        }

        $verification = $this->verifications->submitIdentity(self::member($request), $name, VerificationDocument::from((string) $data['document']), substr($number, -4), $photos);

        return (new IdentityCheckResource($verification))->response()->setStatusCode(202);
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
