<?php

declare(strict_types=1);

// The labels of an invoice or credit note as a PDF file (K-6-05). The figures and names are as issued.
return [
    'invoice' => 'Invoice',
    'credit_note' => 'Credit note',
    'number' => 'Number',
    'issued' => 'Issued',
    'order' => 'Order',
    'corrects' => 'Corrects invoice :number',
    'seller' => 'From',
    'buyer' => 'To',
    'tax_no' => 'Tax number: :number',
    'item' => 'Item',
    'quantity' => 'Qty',
    'unit_price' => 'Unit price',
    'amount' => 'Amount',
    'runs' => ':from to :to',
    'subtotal' => 'Subtotal',
    'discount' => 'Discount',
    'tax' => ':name at :rate%',
    'total' => 'Total',
    // How an invoice names a payment made by bank transfer (K-6-13).
    'bank_transfer' => 'bank transfer',
    'paid_with' => 'Paid with :method',
    'footer' => 'Issued by Marketeka. Keep this copy for your records.',
];
