<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

/**
 * Point 82 (A186): the column of the year before, as the advisor's statements show it – the statement of profit or
 * loss as printed (costs negative), the statement of financial position from the closing balances (= this year's
 * opening). Keys as the rows of the report. Pure.
 */
final class Prior
{
    /**
     * @param  array<string, int>  $closing  last year's closing balances in natural sign (assets, liabilities, equity positive)
     * @param  array<string, int>|null  $pl  last year's statement of profit or loss, null = not known
     * @return array<string, int>
     */
    public static function build(array $closing, int $cash, ?array $pl): array
    {
        $out = [];
        if ($pl !== null) {
            foreach (['revenue', 'cost_of_sales', 'other_income', 'admin_expenses', 'depreciation', 'finance_costs', 'tax_expense'] as $line) {
                $out[$line] = $pl[$line] ?? 0;
            }
            $out['gross_profit'] = $out['revenue'] + $out['cost_of_sales'];
            $out['before_tax'] = $pl['before_tax'] ?? $out['gross_profit'] + $out['other_income'] + $out['admin_expenses'] + $out['depreciation'] + $out['finance_costs'];
            $out['profit'] = $pl['profit'] ?? $out['before_tax'] + $out['tax_expense'];
        }
        $assets = 0;
        foreach (Lines::of(Lines::ASSET) as $line) {
            $out['asset:'.$line] = $line === 'cash' ? $cash : ($closing[$line] ?? 0);
            $assets += $out['asset:'.$line];
        }
        $liabilities = 0;
        foreach (Lines::of(Lines::LIABILITY) as $line) {
            $out['liability:'.$line] = $closing[$line] ?? 0;
            $liabilities += $out['liability:'.$line];
        }
        $out['share_capital'] = $closing['share_capital'] ?? 0;
        $out['retained_earnings'] = $closing['retained_earnings'] ?? 0;
        $out['total_assets'] = $assets;
        $out['total_equity'] = $out['share_capital'] + $out['retained_earnings'];
        $out['total_liabilities'] = $liabilities;
        $out['total_equity_liabilities'] = $out['total_equity'] + $liabilities;

        return $out;
    }
}
