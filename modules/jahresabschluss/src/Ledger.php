<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

/**
 * Point 74: the year's figures, computed – never guessed. A small double-entry ledger, debit-positive:
 *  - opening balances (A156) in their natural sign, cash per account;
 *  - every booking: cash += amount, its line −= amount; a booking without a line goes to "unassigned" (A155);
 *  - a company receipt paid from private money (A161): its line += amount, "Amount due to director" −= amount;
 *  - year-end entries (A157): debit line += amount, credit line −= amount;
 *  - the tax estimate (A160): (profit before tax + expenses not deductible for tax, A170) × rate, unless a year-end
 *    entry already booked tax.
 * The checks (A158): the opening balances balance, the balance sheet balances, the cash per account matches the bank's
 * own closing balance, nothing is unassigned.
 */
final class Ledger
{
    /**
     * @param  array<string, int>  $opening  line => amount in its natural sign
     * @param  array<string, int>  $cashOpening  account id => opening balance
     * @param  list<array{account: string, amount: int, line: string|null, nd?: bool}>  $bookings  nd = not deductible for tax
     * @param  list<array{amount: int, line: string|null, nd?: bool}>  $privateReceipts  amount > 0 = an expense paid privately
     * @param  list<array{amount: int, debit: string, credit: string}>  $entries
     * @param  int  $rateBp  tax rate in basis points (1250 = 12.5 %)
     * @param  array<string, int|null>  $bankClosing  account id => the bank's own closing balance, null = unknown
     * @return array<string, mixed>
     */
    public static function compute(array $opening, array $cashOpening, array $bookings, array $privateReceipts, array $entries, int $rateBp, array $bankClosing = []): array
    {
        $bal = array_fill_keys(array_keys(Lines::ALL), 0);
        $bal['unassigned'] = 0;
        foreach (Lines::OPENING as $line) {
            $bal[$line] += Lines::nature($line) * ($opening[$line] ?? 0);
        }
        $bal['cash'] = array_sum($cashOpening);
        $openingDifference = array_sum($bal);
        $openingRetained = $opening['retained_earnings'] ?? 0;

        $cash = $cashOpening;
        $flows = ['operating' => 0, 'investing' => 0, 'financing' => 0, 'internal' => 0, 'unassigned' => 0];
        $unassigned = 0;
        $open = ['in' => 0, 'out' => 0];
        $nonDeductible = 0;
        foreach ($bookings as $b) {
            $line = $b['line'] !== null && in_array($b['line'], Lines::BOOKABLE, true) ? $b['line'] : 'unassigned';
            $bal['cash'] += $b['amount'];
            $bal[$line] -= $b['amount'];
            $cash[$b['account']] = ($cash[$b['account']] ?? 0) + $b['amount'];
            $flows[self::flow($line)] += $b['amount'];
            $unassigned += $line === 'unassigned' ? 1 : 0;
            if ($line === 'unassigned') {
                $open[$b['amount'] >= 0 ? 'in' : 'out'] += $b['amount'];
            }
            if (($b['nd'] ?? false) && Lines::section($line === 'unassigned' ? 'transfer' : $line) === Lines::PL) {
                $nonDeductible -= $b['amount'];
            }
        }
        $privateTotal = 0;
        $unclear = 0;
        foreach ($privateReceipts as $r) {
            if ($r['line'] === null || ! in_array($r['line'], Lines::BOOKABLE, true)) {
                $unclear++;

                continue;
            }
            $bal[$r['line']] += $r['amount'];
            $bal['director'] -= $r['amount'];
            $privateTotal += $r['amount'];
            $nonDeductible += ($r['nd'] ?? false) && Lines::section($r['line']) === Lines::PL ? $r['amount'] : 0;
        }
        foreach ($entries as $e) {
            $bal[$e['debit']] += $e['amount'];
            $bal[$e['credit']] -= $e['amount'];
        }

        $beforeTax = -array_sum(array_map(static fn (string $l): int => $l === 'tax_expense' ? 0 : $bal[$l], Lines::of(Lines::PL)));
        $estimated = 0;
        $taxBase = $beforeTax + $nonDeductible;
        if ($bal['tax_expense'] === 0 && $rateBp > 0 && $taxBase > 0) {
            $estimated = (int) round($taxBase * $rateBp / 10000);
            $bal['tax_expense'] += $estimated;
            $bal['tax_liability'] -= $estimated;
        }
        $tax = $bal['tax_expense'];
        $profit = $beforeTax - $tax;
        $dividends = $bal['dividends'];
        $retained = $openingRetained + $profit - $dividends;

        $natural = static fn (string $l): int => Lines::nature($l) * $bal[$l];
        $assets = array_sum(array_map($natural, Lines::of(Lines::ASSET)));
        $liabilities = array_sum(array_map($natural, Lines::of(Lines::LIABILITY)));
        $equity = $natural('share_capital') + $retained;

        $cashChecks = [];
        foreach ($cash as $account => $computed) {
            $reported = $bankClosing[$account] ?? null;
            $cashChecks[$account] = ['computed' => $computed, 'reported' => $reported, 'ok' => $reported === null || $reported === $computed];
        }

        return [
            'pl' => array_combine(Lines::of(Lines::PL), array_map(static fn (string $l): int => -$bal[$l], Lines::of(Lines::PL))),
            'gross_profit' => -$bal['revenue'] - $bal['cost_of_sales'],
            'before_tax' => $beforeTax,
            'tax' => $tax,
            'non_deductible' => $nonDeductible,
            'tax_base' => $taxBase,
            'not_assigned' => $open,
            'tax_estimated' => $estimated,
            'profit' => $profit,
            'assets' => array_combine(Lines::of(Lines::ASSET), array_map($natural, Lines::of(Lines::ASSET))),
            'liabilities' => array_combine(Lines::of(Lines::LIABILITY), array_map($natural, Lines::of(Lines::LIABILITY))),
            'share_capital' => $natural('share_capital'),
            'equity_changes' => ['opening' => $openingRetained, 'profit' => $profit, 'dividends' => -$dividends, 'closing' => $retained],
            'total_assets' => $assets,
            'total_liabilities' => $liabilities,
            'total_equity' => $equity,
            'total_equity_liabilities' => $equity + $liabilities,
            'tax_due' => max(0, $natural('tax_liability')),
            'cash_flow' => $flows + ['opening' => array_sum($cashOpening), 'closing' => $bal['cash'], 'change' => $bal['cash'] - array_sum($cashOpening)],
            'cash_accounts' => $cashChecks,
            'private_total' => $privateTotal,
            'checks' => [
                'opening' => $openingDifference,
                'balance' => $assets - $liabilities - $equity,
                'transfers' => $bal['transfer'],
                'unassigned' => $unassigned,
                'unclear' => $unclear,
                'cash' => count(array_filter($cashChecks, static fn (array $c): bool => ! $c['ok'])),
            ],
        ];
    }

    /** Where a booking's money shows in the cash flow statement (direct method). */
    private static function flow(string $line): string
    {
        return match ($line) {
            'equipment' => 'investing',
            'share_capital', 'director', 'dividends' => 'financing',
            'transfer' => 'internal',
            'unassigned' => 'unassigned',
            default => 'operating',
        };
    }
}
