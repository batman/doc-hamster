<?php

declare(strict_types=1);

use DocHamsterModules\Jahresabschluss\Ledger;

require_once __DIR__.'/../../../modules/jahresabschluss/src/Lines.php';
require_once __DIR__.'/../../../modules/jahresabschluss/src/Ledger.php';

/*
| Point 74 (A155-A161): the Jahresabschluss module's calculation – synthetic figures only.
*/

function yearEnd(array $bookings = [], array $private = [], array $entries = [], int $rate = 0, array $opening = [], array $cashOpening = ['a' => 0], array $bank = []): array
{
    return Ledger::compute($opening, $cashOpening, $bookings, $private, $entries, $rate, $bank);
}

it('turns bookings into profit, cash and a balanced balance sheet', function (): void {
    $r = yearEnd([
        ['account' => 'a', 'amount' => 100000, 'line' => 'share_capital'],
        ['account' => 'a', 'amount' => 500000, 'line' => 'revenue'],
        ['account' => 'a', 'amount' => -120000, 'line' => 'admin_expenses'],
        ['account' => 'a', 'amount' => -30000, 'line' => 'cost_of_sales'],
    ]);

    expect($r['pl']['revenue'])->toBe(500000)
        ->and($r['pl']['admin_expenses'])->toBe(-120000)
        ->and($r['gross_profit'])->toBe(470000)
        ->and($r['before_tax'])->toBe(350000)
        ->and($r['profit'])->toBe(350000)
        ->and($r['assets']['cash'])->toBe(450000)
        ->and($r['share_capital'])->toBe(100000)
        ->and($r['equity_changes']['closing'])->toBe(350000)
        ->and($r['total_assets'])->toBe($r['total_liabilities'] + $r['total_equity'])
        ->and($r['checks'])->toBe(['opening' => 0, 'balance' => 0, 'transfers' => 0, 'unassigned' => 0, 'unclear' => 0, 'cash' => 0])
        ->and($r['cash_flow']['operating'])->toBe(350000)
        ->and($r['cash_flow']['financing'])->toBe(100000)
        ->and($r['cash_flow']['closing'])->toBe(450000);
});

it('estimates the tax from the profit before tax and keeps what was paid', function (): void {
    $r = yearEnd([
        ['account' => 'a', 'amount' => 1000000, 'line' => 'revenue'],
        ['account' => 'a', 'amount' => -400000, 'line' => 'admin_expenses'],
        ['account' => 'a', 'amount' => -20000, 'line' => 'tax_liability'],
    ], rate: 1250);

    expect($r['before_tax'])->toBe(600000)
        ->and($r['tax'])->toBe(75000)
        ->and($r['tax_estimated'])->toBe(75000)
        ->and($r['profit'])->toBe(525000)
        ->and($r['tax_due'])->toBe(55000)
        ->and($r['checks']['balance'])->toBe(0);
});

it('books no tax on a loss and lets a year-end tax entry win over the estimate', function (): void {
    expect(yearEnd([['account' => 'a', 'amount' => -5000, 'line' => 'admin_expenses']], rate: 1250)['tax'])->toBe(0);

    $r = yearEnd([['account' => 'a', 'amount' => 100000, 'line' => 'revenue']], entries: [['amount' => 9000, 'debit' => 'tax_expense', 'credit' => 'tax_liability']], rate: 1250);
    expect($r['tax'])->toBe(9000)->and($r['tax_estimated'])->toBe(0)->and($r['tax_due'])->toBe(9000);
});

it('puts privately paid company receipts on their line and owes them to the director', function (): void {
    $r = yearEnd(private: [['amount' => 4590, 'line' => 'admin_expenses'], ['amount' => 1000, 'line' => null]]);

    expect($r['pl']['admin_expenses'])->toBe(-4590)
        ->and($r['liabilities']['director'])->toBe(4590)
        ->and($r['private_total'])->toBe(4590)
        ->and($r['checks']['unclear'])->toBe(1)
        ->and($r['checks']['balance'])->toBe(0);
});

it('applies depreciation and accruals as year-end entries', function (): void {
    $r = yearEnd(
        [['account' => 'a', 'amount' => -300000, 'line' => 'equipment']],
        entries: [
            ['amount' => 100000, 'debit' => 'depreciation', 'credit' => 'equipment'],
            ['amount' => 15000, 'debit' => 'admin_expenses', 'credit' => 'accruals'],
        ],
        opening: ['share_capital' => 300000],
        cashOpening: ['a' => 300000],
    );

    expect($r['assets']['equipment'])->toBe(200000)
        ->and($r['liabilities']['accruals'])->toBe(15000)
        ->and($r['profit'])->toBe(-115000)
        ->and($r['cash_flow']['investing'])->toBe(-300000)
        ->and($r['checks']['balance'])->toBe(0);
});

it('shows every check that fails', function (): void {
    $r = yearEnd(
        [
            ['account' => 'a', 'amount' => -5000, 'line' => null],
            ['account' => 'a', 'amount' => -10000, 'line' => 'transfer'],
            ['account' => 'b', 'amount' => 9000, 'line' => 'transfer'],
        ],
        opening: ['share_capital' => 1000],
        cashOpening: ['a' => 0, 'b' => 0],
        bank: ['a' => -15000, 'b' => 9500],
    );

    expect($r['checks']['opening'])->toBe(-1000)
        ->and($r['checks']['unassigned'])->toBe(1)
        ->and($r['checks']['transfers'])->toBe(1000)
        ->and($r['checks']['cash'])->toBe(1)
        ->and($r['cash_accounts']['b'])->toBe(['computed' => 9000, 'reported' => 9500, 'ok' => false])
        ->and($r['checks']['balance'])->not->toBe(0);
});

it('adds expenses that are not deductible to the tax base and shows what is not assigned', function (): void {
    $r = yearEnd([
        ['account' => 'a', 'amount' => 100000, 'line' => 'revenue'],
        ['account' => 'a', 'amount' => -20000, 'line' => 'admin_expenses', 'nd' => true],
        ['account' => 'a', 'amount' => -5000, 'line' => null],
        ['account' => 'a', 'amount' => 700, 'line' => null],
    ], rate: 1500);

    expect($r['before_tax'])->toBe(80000)
        ->and($r['non_deductible'])->toBe(20000)
        ->and($r['tax_base'])->toBe(100000)
        ->and($r['tax'])->toBe(15000)
        ->and($r['not_assigned'])->toBe(['in' => 700, 'out' => -5000]);
});
