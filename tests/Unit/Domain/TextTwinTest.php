<?php

declare(strict_types=1);

use App\Domain\Assistant\TextTwin;

/*
| Point 56: nearly the same text = a copy or a second scan of the same paper (pure).
*/

function letter(string $date, string $number, string $amount, string $extra = ''): string
{
    return "Muster Handwerk GmbH Musterstraße 1 12345 Musterstadt Telefon 0123 456789 Kundennummer 4711
        Rechnung Nr. {$number} vom {$date} Sehr geehrte Damen und Herren, wir berechnen Ihnen für die ausgeführten
        Arbeiten an Ihrer Heizungsanlage im Erdgeschoss folgende Leistungen: Wartung des Brenners, Austausch der Dichtung,
        Prüfung der Abgaswerte und Reinigung des Kessels. Material und Anfahrt sind enthalten. Gesamtbetrag {$amount} EUR
        zahlbar innerhalb von vierzehn Tagen ohne Abzug auf unser Konto. Mit freundlichen Grüßen Ihr Team {$extra}";
}

it('finds a copy with a few reading errors', function (): void {
    $scan = letter('03.11.2026', 'RE-2026-0042', '404,60');
    $print = str_replace(['Heizungsanlage', 'Dichtung'], ['Heizungsan1age', 'Dichtunq'], $scan);

    expect(TextTwin::same(TextTwin::tokens($scan), TextTwin::tokens($print)))->toBeTrue();
});

it('keeps apart the next bill of the same sender (other date, number and amount)', function (): void {
    $november = letter('03.11.2026', 'RE-2026-0042', '404,60');
    $december = letter('03.12.2026', 'RE-2026-0057', '512,30');

    expect(TextTwin::same(TextTwin::tokens($november), TextTwin::tokens($december)))->toBeFalse();
});

it('never counts short texts and texts of very different length', function (): void {
    $short = 'Kassenbon Bäckerei Brot 3,20 EUR';
    $long = letter('03.11.2026', 'RE-2026-0042', '404,60');

    expect(TextTwin::same(TextTwin::tokens($short), TextTwin::tokens($short)))->toBeFalse()
        ->and(TextTwin::same(TextTwin::tokens($long), TextTwin::tokens($long.' '.implode(' ', array_map(static fn (int $i): string => 'wort'.chr(97 + $i % 26).chr(97 + intdiv($i, 26)), range(1, 60))))))->toBeFalse()
        ->and(TextTwin::closeInSize(75, 100))->toBeTrue()
        ->and(TextTwin::closeInSize(74, 100))->toBeFalse();
});

it('splits words from numbers', function (): void {
    $t = TextTwin::tokens('Rechnung RE-2026-0042 vom 03.11.2026 über 54,00 EUR a');

    expect(array_keys($t['words']))->toBe(['rechnung', 'vom', 'über', 'eur'])
        ->and(array_keys($t['numbers']))->toBe(['#20260042', '#03112026', '#5400']);
});
