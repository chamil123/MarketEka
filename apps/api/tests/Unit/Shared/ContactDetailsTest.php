<?php

declare(strict_types=1);

use App\Shared\I18n\ContactDetails;

/** Contact details in an ad's text (07 §5): found where they are, and not in prices, years or mileage. */
it('finds phone numbers as Sri Lankans write them', function (string $text): void {
    expect(ContactDetails::phone($text))->toBeTrue($text);
})->with([
    'Call 0771234567 now',
    'call 077 123 4567',
    'Tel: 077-1234567',
    '+94 77 123 4567',
    '0094771234567',
    '011 2345678',
    'කතා කරන්න 077 123 4567',
    '(077) 123 4567',
    'abc 12345678901',
]);

it('lets prices, years and mileage through', function (string $text): void {
    expect(ContactDetails::phone($text))->toBeFalse($text);
})->with([
    'Rs. 4,850,000',
    'Price 4850000, negotiable',
    'Models 2015 2016 2017',
    'Mileage 150000 km, 1994 model',
    '0 accidents, 1 owner',
    'ලක්ෂ 48.5',
]);

it('finds email addresses and links, and only them', function (): void {
    expect(ContactDetails::in('mail nimali@example.com'))->toBeTrue()
        ->and(ContactDetails::in('see www.example.com'))->toBeTrue()
        ->and(ContactDetails::in('https://wa.me/94771234567'))->toBeTrue()
        ->and(ContactDetails::in('more at cars.lk'))->toBeTrue()
        ->and(ContactDetails::in('Toyota Axio 2017, one owner. Full service record.'))->toBeFalse()
        ->and(ContactDetails::in('Version 2.0 engine, 1.5 l'))->toBeFalse();
});

it('shows staff what it found, as written (K-2-17)', function (): void {
    expect(ContactDetails::firstContact('Call 077 123 4567 after 6'))->toBe('077 123 4567')
        ->and(ContactDetails::firstContact('mail nimali@example.com today'))->toBe('nimali@example.com')
        ->and(ContactDetails::firstContact('Rs. 4,850,000, 2017 model'))->toBeNull()
        ->and(ContactDetails::firstLink('see www.example.lk/cars for more'))->toBe('www.example.lk/cars')
        ->and(ContactDetails::firstLink('Chat: https://wa.me/94771234567.'))->toBe('https://wa.me/94771234567.')
        ->and(ContactDetails::firstLink('more at cars.lk'))->toBe('cars.lk')
        ->and(ContactDetails::firstLink('Version 2.0 engine'))->toBeNull();
});
