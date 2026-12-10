<?php

declare(strict_types=1);

use DocHamsterModules\Jahresabschluss\Depreciation;
use DocHamsterModules\Jahresabschluss\Lines;
use DocHamsterModules\Jahresabschluss\Prior;

require_once __DIR__.'/../../../modules/jahresabschluss/src/Depreciation.php';
require_once __DIR__.'/../../../modules/jahresabschluss/src/Lines.php';
require_once __DIR__.'/../../../modules/jahresabschluss/src/Prior.php';

/*
| Point 82: straight-line depreciation (A184) and the column of the year before (A186) – synthetic figures.
*/

it('spreads the cost evenly over the useful life and the last year takes the rest', function (): void {
    $years = array_map(static fn (int $y): int => Depreciation::forYear(1000000, 2030, 3, $y), [2029, 2030, 2031, 2032, 2033]);

    expect($years)->toBe([0, 333333, 333333, 333334, 0])
        ->and(array_sum($years))->toBe(1000000)
        ->and(Depreciation::forYear(500000, 2030, 0, 2030))->toBe(0);
});

it('builds the column of the year before from the closing balances and the profit or loss', function (): void {
    $prior = Prior::build(['equipment' => 1200000, 'payables' => 300000, 'share_capital' => 100000, 'retained_earnings' => 1100000], 300000,
        ['revenue' => 9000000, 'admin_expenses' => -1250000]);

    expect($prior['gross_profit'])->toBe(9000000)
        ->and($prior['before_tax'])->toBe(7750000)
        ->and($prior['profit'])->toBe(7750000)
        ->and($prior['asset:cash'])->toBe(300000)
        ->and($prior['total_assets'])->toBe(1500000)
        ->and($prior['total_equity_liabilities'])->toBe(1500000)
        ->and(Prior::build([], 0, null))->not->toHaveKey('revenue')
        ->and(Lines::english('depreciation'))->toBe('Depreciation');
});
