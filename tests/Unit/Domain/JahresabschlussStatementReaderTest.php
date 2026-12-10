<?php

declare(strict_types=1);

use DocHamsterModules\Jahresabschluss\StatementReader;

require_once __DIR__.'/../../../modules/jahresabschluss/src/StatementReader.php';

/*
| Point 78 (A173): the opening balances read from last year's audited statements – synthetic text in the usual layout.
*/

it('reads the statement of financial position by its line names', function (): void {
    $text = <<<'TXT'
    MUSTER LTD
    STATEMENT OF PROFIT OR LOSS
    Revenue   5   90,000   80,000
    MUSTER LTD
    STATEMENT OF FINANCIAL POSITION
    31 December 2030
    2030   2029
    Note   €   €
    ASSETS
    Property, plant and equipment   13   12,000   -
    Total non-current assets   12,000   -
    Receivables   14   1,500   -
    Cash at bank and in hand   15   4,250.50   3,000
    Total assets   17,750.50   3,000
    EQUITY AND LIABILITIES
    Share capital   16   1,000   1,000
    Retained earnings /(accumulated losses)   (2,249.50)   500
    Total equity   (1,249.50)   1,500
    Trade and other payables   17   9,000   1,500
    Trade and other payables   17   8,000   -
    Current tax liabilities   18   2,000   -
    Total liabilities   19,000   1,500
    MUSTER LTD
    STATEMENT OF CHANGES IN EQUITY
    Share capital   1,000
    TXT;

    expect(StatementReader::read($text))->toBe(['year' => 2030, 'values' => [
        'equipment' => 1200000, 'receivables' => 150000, 'cash' => 425050, 'share_capital' => 100000,
        'retained_earnings' => -224950, 'payables' => 1700000, 'tax_liability' => 200000,
    ]]);
});

it('reads figures as statements write them and finds nothing in other texts', function (): void {
    expect(StatementReader::minor('186,100'))->toBe(18610000)
        ->and(StatementReader::minor('(35,088)'))->toBe(-3508800)
        ->and(StatementReader::minor('1,234.50'))->toBe(123450)
        ->and(StatementReader::minor('-'))->toBe(0)
        ->and(StatementReader::read('Rechnung Nr. 4711 Betrag 12,00 EUR'))->toBeNull();
});
