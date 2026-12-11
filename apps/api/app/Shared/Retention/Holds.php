<?php

declare(strict_types=1);

namespace App\Shared\Retention;

use Illuminate\Contracts\Container\Container;

/**
 * Every hold on records, from the modules that can hold them (K-4-19). A rule asks before it
 * deletes or empties: `$holds->without('conversation', $ids)`; and a rule that deletes a member's
 * records leaves out the members held whole (`members()`, a legal hold, K-4-20).
 */
final class Holds
{
    public const string CONVERSATION = 'conversation';

    public const string LISTING = 'listing';

    public function __construct(private readonly Container $app) {}

    /**
     * The ids no hold keeps.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function without(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $held = [];
        foreach ($this->holders() as $holder) {
            $held = [...$held, ...$holder->held($type, $ids)];
        }

        return array_values(array_diff($ids, $held));
    }

    /**
     * The members held whole, for `whereNotIn`: nothing of theirs may go yet.
     *
     * @return list<int>
     */
    public function members(): array
    {
        $held = [];
        foreach ($this->holders() as $holder) {
            $held = [...$held, ...$holder->members()];
        }

        return array_values(array_unique($held));
    }

    /** @return iterable<HoldsRecords> */
    private function holders(): iterable
    {
        /** @var iterable<HoldsRecords> */
        return $this->app->tagged(HoldsRecords::TAG);
    }
}
