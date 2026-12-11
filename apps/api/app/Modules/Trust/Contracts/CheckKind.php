<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * Why a decision gets a second look (K-2-19, MODERATION.md §1.5, §2): a removal under a severe
 * rule, which a second staff member confirms; or an ad the risk rules approved, sampled.
 */
enum CheckKind: string
{
    case SecondReview = 'second_review';
    case Sample = 'sample';
}
