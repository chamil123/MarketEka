<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Photos of an ad that are also on ads of other accounts (K-7-07): the same picture by its
 * perceptual hash, whatever its size or compression. It says what was found, not why: a dealer's
 * stock photo, one person with two accounts and a scammer who copied an ad all look the same
 * here, so a person reads the ad.
 */
final readonly class ReusedPhotos
{
    /**
     * @param  list<string>  $examples  public ids of some of those ads: the ones staff removed first, then the newest. Never a deleted ad: it is counted, but staff cannot open it
     */
    public function __construct(
        /** How many of the ad's photos were found elsewhere. */
        public int $photos,
        /** On how many ads of other accounts. */
        public int $ads,
        /** Of how many other accounts. */
        public int $accounts,
        /** How many of those ads staff removed. */
        public int $removed,
        public array $examples,
    ) {}
}
