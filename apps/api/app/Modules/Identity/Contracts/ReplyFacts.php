<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * How a member answers the buyers who write to them (K-4-09, TRS-05), over the conversations of
 * config/members.php `replies.days`: how many there were, how many they answered, and how long
 * they usually took (the median, in seconds; null when they answered none).
 */
final readonly class ReplyFacts
{
    /** Upper bounds of the speeds a buyer reads, in seconds: within an hour, a few hours, a day. */
    private const array SPEEDS = ['hour' => 3_600, 'hours' => 14_400, 'day' => 86_400];

    public function __construct(
        public int $conversations,
        public int $replied,
        public ?int $typicalSeconds,
    ) {}

    /** The share answered, in whole per cent. */
    public function rate(): int
    {
        return $this->conversations === 0 ? 0 : (int) round(100 * $this->replied / $this->conversations);
    }

    /**
     * What buyers are shown: how fast and how often the member answers.
     *
     * @return array{speed: 'hour'|'hours'|'day'|'days', rate: int}
     */
    public function shown(): array
    {
        return ['speed' => $this->speed(), 'rate' => $this->rate()];
    }

    /**
     * How fast they usually answer, as a buyer reads it: within an hour, within a few hours,
     * within a day, or more than a day.
     *
     * @return 'hour'|'hours'|'day'|'days'
     */
    public function speed(): string
    {
        foreach (self::SPEEDS as $speed => $seconds) {
            if ($this->typicalSeconds !== null && $this->typicalSeconds <= $seconds) {
                return $speed;
            }
        }

        return 'days';
    }
}
