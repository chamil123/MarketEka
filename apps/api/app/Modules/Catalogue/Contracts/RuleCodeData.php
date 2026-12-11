<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * A published posting rule (K-2-18, BR7): its code, what breaking it leads to, and the texts the
 * seller reads in their language: the title, why, and how to fix it.
 */
final readonly class RuleCodeData
{
    /**
     * @param  array<string, string>  $groupNames  locale code => the group's name
     * @param  array<string, string>  $titles  locale code => title
     * @param  array<string, string>  $explanations  locale code => why the rule exists
     * @param  array<string, string>|null  $fixHints  locale code => how to fix the ad; null when it cannot be fixed
     * @param  list<string>  $appliesTo  category keys the rule is about; empty: every category
     * @param  bool  $appealable  whether the seller may appeal a decision under it (all but L01 and A02)
     */
    public function __construct(
        public string $code,
        public string $group,
        public array $groupNames,
        public RuleDecision $decision,
        public RuleSeverity $severity,
        public array $titles,
        public array $explanations,
        public ?array $fixHints,
        public array $appliesTo,
        public bool $active,
        public bool $appealable = true,
    ) {}

    public function title(Locale $locale): string
    {
        return $this->titles[$locale->value] ?? $this->titles[Locale::fallback()->value] ?? $this->code;
    }

    public function explanation(Locale $locale): string
    {
        return $this->explanations[$locale->value] ?? $this->explanations[Locale::fallback()->value] ?? '';
    }

    public function fixHint(Locale $locale): ?string
    {
        if ($this->fixHints === null) {
            return null;
        }

        return $this->fixHints[$locale->value] ?? $this->fixHints[Locale::fallback()->value] ?? null;
    }

    public function groupName(Locale $locale): string
    {
        return $this->groupNames[$locale->value] ?? $this->groupNames[Locale::fallback()->value] ?? $this->group;
    }

    /** May staff return an ad to its seller under this rule? Only for what the seller can fix. */
    public function returns(): bool
    {
        return $this->decision === RuleDecision::Return;
    }

    /** May staff remove an ad under this rule? For what cannot be published, and for account problems. */
    public function removes(): bool
    {
        return $this->decision === RuleDecision::Remove || $this->decision === RuleDecision::Account;
    }
}
