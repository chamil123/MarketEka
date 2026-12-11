<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;

final class RulesController
{
    public function __construct(private readonly RuleCodes $rules) {}

    /**
     * The published posting rules (K-2-18, BR7), by group, in the request's language: what is not
     * allowed and why, and how to fix an ad that breaks a rule it can be fixed for. Every return or
     * removal of an ad names one of these codes.
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        $locale = Locale::current();
        $groups = [];
        foreach ($this->rules->all() as $rule) {
            $groups[$rule->group] ??= ['key' => $rule->group, 'name' => $rule->groupName($locale), 'rules' => []];
            $groups[$rule->group]['rules'][] = self::rule($rule, $locale);
        }

        return response()->json([
            /** @var list<array{key: string, name: string, rules: list<array{code: string, title: string, explanation: string, fix_hint: string|null, decision: string}>}> Groups in published order: P prohibited items, G extra checks, C ad content, D duplicates and spam, F scams, A accounts, L legal requests. */
            'data' => array_values($groups),
        ]);
    }

    /**
     * @return array{code: string, title: string, explanation: string, fix_hint: string|null, decision: string}
     */
    private static function rule(RuleCodeData $rule, Locale $locale): array
    {
        return [
            'code' => $rule->code,
            'title' => $rule->title($locale),
            'explanation' => $rule->explanation($locale),
            // How to fix an ad that breaks it; null when it cannot be published at all.
            'fix_hint' => $rule->fixHint($locale),
            // remove, return (to fix) or account (an action on the account).
            'decision' => $rule->decision->value,
        ];
    }
}
