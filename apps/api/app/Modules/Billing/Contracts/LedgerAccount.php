<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * The accounts of the ledger (11 §10). Each money event writes entries whose debits equal their
 * credits; revenue reports are read from here only.
 *
 *   gateway      money the gateway holds for us, until it pays out (reconciled in K-6-04)
 *   revenue      what we earned, without tax
 *   tax          tax collected (Q26: no tax lines until it is answered)
 *   gateway_fee  what the gateway charged
 */
enum LedgerAccount: string
{
    case Gateway = 'gateway';
    case Revenue = 'revenue';
    case Tax = 'tax';
    case GatewayFee = 'gateway_fee';
}
