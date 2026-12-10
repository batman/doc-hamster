<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

/**
 * Point 74: the lines of the statements. Each has a section and a nature: +1 = a debit line (assets, expenses),
 * -1 = a credit line (income, liabilities, equity). Amounts are kept debit-positive in the ledger; the statements show
 * them in their natural sign. The English names follow the usual small-company IFRS statements.
 */
final class Lines
{
    public const PL = 'pl';

    public const ASSET = 'asset';

    public const LIABILITY = 'liability';

    public const EQUITY = 'equity';

    public const INTERNAL = 'internal';

    /** key => [section, nature, English name] – in statement order. */
    public const array ALL = [
        'revenue' => [self::PL, -1, 'Revenue'],
        'cost_of_sales' => [self::PL, 1, 'Cost of sales'],
        'other_income' => [self::PL, -1, 'Other operating income'],
        'admin_expenses' => [self::PL, 1, 'Administration expenses'],
        'depreciation' => [self::PL, 1, 'Depreciation'],
        'finance_costs' => [self::PL, 1, 'Finance costs'],
        'tax_expense' => [self::PL, 1, 'Tax'],
        'equipment' => [self::ASSET, 1, 'Property, plant and equipment'],
        'receivables' => [self::ASSET, 1, 'Trade and other receivables'],
        'prepayments' => [self::ASSET, 1, 'Prepayments'],
        'cash' => [self::ASSET, 1, 'Cash at bank and in hand'],
        'payables' => [self::LIABILITY, -1, 'Trade and other payables'],
        'accruals' => [self::LIABILITY, -1, 'Accruals'],
        'director' => [self::LIABILITY, -1, 'Amount due to director'],
        'tax_liability' => [self::LIABILITY, -1, 'Current tax liabilities'],
        'share_capital' => [self::EQUITY, -1, 'Share capital'],
        'retained_earnings' => [self::EQUITY, -1, 'Retained earnings'],
        'dividends' => [self::EQUITY, 1, 'Dividends'],
        'transfer' => [self::INTERNAL, 1, 'Transfers between own accounts'],
    ];

    /** Lines a booking or a receipt may be put on – not the computed ones. */
    public const array BOOKABLE = [
        'revenue', 'cost_of_sales', 'other_income', 'admin_expenses', 'finance_costs', 'equipment', 'receivables',
        'prepayments', 'payables', 'accruals', 'director', 'tax_liability', 'share_capital', 'dividends', 'transfer',
    ];

    /** Lines with an opening balance (A156). Cash is opened per account. */
    public const array OPENING = [
        'equipment', 'receivables', 'prepayments', 'payables', 'accruals', 'director', 'tax_liability', 'share_capital',
        'retained_earnings',
    ];

    /** Lines a year-end entry may use (A157). */
    public const array ENTRY = [
        'cost_of_sales', 'admin_expenses', 'depreciation', 'finance_costs', 'tax_expense', 'revenue', 'other_income',
        'equipment', 'receivables', 'prepayments', 'payables', 'accruals', 'director', 'tax_liability', 'dividends',
    ];

    public static function section(string $line): string
    {
        return self::ALL[$line][0];
    }

    public static function nature(string $line): int
    {
        return self::ALL[$line][1];
    }

    public static function english(string $line): string
    {
        return self::ALL[$line][2];
    }

    /** @return list<string> */
    public static function of(string $section): array
    {
        return array_keys(array_filter(self::ALL, static fn (array $l): bool => $l[0] === $section));
    }
}
