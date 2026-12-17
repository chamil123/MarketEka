<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use App\Modules\Trust\Contracts\SellerRisk;
use App\Modules\Trust\Contracts\SellerRiskLine;

/**
 * A seller's risk score as staff read it (K-7-10), on the member's page and beside an ad in
 * review: the score, its band, and every line that counted as a sentence in the staff member's
 * language with its points. It is information: no screen acts on it.
 */
final readonly class SellerRiskView
{
    public function __construct(private SellerRisk $risk) {}

    /**
     * @return array{score: int, band: string, lines: list<array{factor: string, text: string, points: int}>}
     */
    public function of(int $memberId): array
    {
        $score = $this->risk->of($memberId);

        return [
            'score' => $score->score,
            'band' => $score->band->value,
            'lines' => array_map(static fn (SellerRiskLine $line): array => [
                'factor' => $line->factor->value,
                'text' => (string) __("backoffice::members.risk.factors.{$line->factor->value}", ['count' => $line->count ?? 0, 'days' => $line->days ?? 0]),
                'points' => $line->points,
            ], $score->lines),
        ];
    }
}
