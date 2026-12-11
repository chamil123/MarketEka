<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Controllers;

use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Http\Resources\AppealResource;
use App\Shared\Http\ApiException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Appealing a decision on one of the member's ads (K-2-19; data/policy APPEALS): once per return
 * or removal, within 14 days, decided by a different staff member. Rules L01 and A02 are not
 * appealed this way.
 */
final class MyAppealController
{
    public function __construct(private readonly Appeals $appeals) {}

    /**
     * Whether the ad's last decision can be appealed, or where its appeal is.
     *
     * @throws ApiException not_found (another member's ad, or none)
     */
    public function show(Request $request, string $id): AppealResource
    {
        return new AppealResource($this->appeals->forSeller($id, self::userId($request)) ?? throw new ApiException('not_found', 'errors.not_found', 404));
    }

    /**
     * Appeals the ad's last return or removal, saying why it is wrong.
     *
     * @throws ApiException not_found, appeal_not_allowed (409: nothing to appeal, the rule is not appealed this way, the days are over, or already appealed)
     * @throws ValidationException text (20 to 1000 characters)
     */
    public function store(Request $request, string $id): AppealResource
    {
        $data = $request->validate([
            // Why the decision is wrong, in the seller's words: 20 to 1000 characters.
            'text' => ['required', 'string', 'max:4000'],
        ]);

        return new AppealResource($this->appeals->send($id, self::userId($request), (string) $data['text']));
    }

    private static function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
