<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

use App\Shared\I18n\Locale;

/**
 * What a member of a business's team may do (08 §10; K-5-02, BIZ-03). The owner runs the
 * business: its profile, shop page, team, plan and billing, and all its ads. A manager manages ads
 * and leads, without billing; an agent answers leads and manages their own ads. `TeamSeat` says
 * whose ads and leads each one sees: the lead inbox (K-5-04) and the team's tools for its ads
 * (K-5-05) ask it.
 */
enum TeamRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Agent = 'agent';

    /**
     * The roles an owner can give: there is one owner, the member who applied.
     *
     * @return list<self>
     */
    public static function invitable(): array
    {
        return [self::Manager, self::Agent];
    }

    /** @return list<string> */
    public static function invitableValues(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::invitable());
    }

    public function label(?Locale $locale = null): string
    {
        return (string) __("business::team.roles.{$this->value}", [], ($locale ?? Locale::current())->value);
    }

    /** What the role may do, in a sentence. */
    public function help(?Locale $locale = null): string
    {
        return (string) __("business::team.role_help.{$this->value}", [], ($locale ?? Locale::current())->value);
    }
}
