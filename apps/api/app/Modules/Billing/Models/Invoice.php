<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * An invoice, or a refund's credit note (K-6-05; 11 §10). Never changed or deleted after issue:
 * a correction is a credit note with its own number.
 *
 * @property int $id
 * @property int $market_id
 * @property int $order_id
 * @property int|null $payment_id
 * @property string $kind
 * @property int|null $corrects_id
 * @property int|null $refund_id the refund a credit note is for: one each, so a payment can be refunded in parts
 * @property string $number
 * @property int $year
 * @property int $sequence
 * @property CarbonImmutable $issued_at
 * @property string $buyer_name
 * @property string|null $buyer_tax_no
 * @property list<array{product: string, name: string, quantity: int, unit_price_minor: int, amount_minor: int, starts_at: string|null, ends_at: string|null}> $lines
 * @property list<array{name: string, rate_percent: int|float, amount_minor: int}> $tax_lines
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property string $currency
 * @property string|null $pdf_key
 * @property CarbonImmutable $created_at
 */
final class Invoice extends Model
{
    public const string INVOICE = 'invoice';

    public const string CREDIT_NOTE = 'credit_note';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('An invoice is never changed after issue: issue a credit note.');
        });
        self::deleting(static function (): never {
            throw new LogicException('An invoice is never deleted.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
            'lines' => 'array', 'tax_lines' => 'array',
            'year' => 'integer', 'sequence' => 'integer', 'subtotal_minor' => 'integer', 'discount_minor' => 'integer',
            'tax_minor' => 'integer', 'total_minor' => 'integer', 'payment_id' => 'integer', 'corrects_id' => 'integer', 'refund_id' => 'integer',
        ];
    }
}
