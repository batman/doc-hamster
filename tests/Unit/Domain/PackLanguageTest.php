<?php

declare(strict_types=1);

use App\Domain\ReceiptPack\PackLanguage;
use App\Domain\ReceiptPack\PackPeriod;

/*
| Point 73 (F33): a pack comes in the language of the people it is for; the file name follows it.
*/

it('picks the language most pack readers use, else the own one', function (): void {
    expect(PackLanguage::pick(['en' => 1], 'de'))->toBe('en')
        ->and(PackLanguage::pick([], 'de'))->toBe('de')
        ->and(PackLanguage::pick(['en' => 1, 'de' => 1], 'de'))->toBe('de')
        ->and(PackLanguage::pick(['en' => 2, 'de' => 1], 'de'))->toBe('en')
        ->and(PackLanguage::pick(['xx' => 3], 'en'))->toBe('en')
        ->and(PackLanguage::pick([], 'xx'))->toBe('de');
});

it('names the pack file in its language', function (): void {
    expect(PackPeriod::fileName('2026-Q3', 2))->toBe('Belegpaket_2026-Q3_v2.pdf')
        ->and(PackPeriod::fileName('2026', 1, 'en'))->toBe('Receipt_pack_2026_v1.pdf');
});
