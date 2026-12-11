<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * A moderation decision as staff read it on the appeal and second-look pages (K-2-19): what was
 * decided, under which rule (its title in the staff member's language), the note the seller read,
 * the internal note, who decided and when.
 */
final readonly class DecisionSummary
{
    public function __construct(
        private RuleCodes $rules,
        private StaffAccounts $staff,
        private LocalTimes $times,
    ) {}

    /**
     * @param  array{outcome: string, rule_code: string|null, note_to_seller: string|null, internal_note: string|null, staff_id: int|null, at: string}  $decision
     * @return array{outcome: string, rule_code: string|null, rule_title: string|null, note_to_seller: string|null, internal_note: string|null, by: string|null, at: string}
     */
    public function of(array $decision, Locale $locale): array
    {
        $rule = $decision['rule_code'] === null ? null : $this->rules->find($decision['rule_code']);

        return [
            'outcome' => $decision['outcome'],
            'rule_code' => $decision['rule_code'],
            'rule_title' => $rule?->title($locale),
            'note_to_seller' => $decision['note_to_seller'],
            'internal_note' => $decision['internal_note'],
            // Null: the risk rules decided.
            'by' => $decision['staff_id'] === null ? null : $this->name($decision['staff_id']),
            'at' => $this->time($decision['at']),
        ];
    }

    public function name(?int $staffId): ?string
    {
        return $staffId === null ? null : ($this->staff->names([$staffId])[$staffId] ?? "#{$staffId}");
    }

    public function time(?string $iso): string
    {
        return $iso === null ? '' : $this->times->dateTime(CarbonImmutable::parse($iso));
    }
}
