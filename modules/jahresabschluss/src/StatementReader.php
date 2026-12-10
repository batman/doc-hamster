<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

/**
 * Point 78 (A173): reads the statement of financial position of a year's audited financial statements from their
 * recognised text – by the fixed English line names, never guessed. A line reads "Label   [note]   this year   last
 * year"; the first figure after an optional note number is the one at the year end. Brackets are negative, "-" is nil.
 * Several lines of the same kind (e.g. non-current and current payables) are added up; totals are left out.
 */
final class StatementReader
{
    /** Label start (lower case) => line; the first that fits wins. */
    private const array LABELS = [
        'property, plant and equipment' => 'equipment',
        'trade and other receivables' => 'receivables',
        'other receivables' => 'receivables',
        'receivables' => 'receivables',
        'prepayments' => 'prepayments',
        'cash at bank' => 'cash',
        'cash and cash equivalents' => 'cash',
        'share capital' => 'share_capital',
        'retained earnings' => 'retained_earnings',
        'accumulated losses' => 'retained_earnings',
        'accumulated profits' => 'retained_earnings',
        'amount due to director' => 'director',
        'amounts due to director' => 'director',
        "director's current account" => 'director',
        'directors current account' => 'director',
        'trade and other payables' => 'payables',
        'other payables' => 'payables',
        'payables' => 'payables',
        'accruals' => 'accruals',
        'accrued expenses' => 'accruals',
        'current tax liabilities' => 'tax_liability',
        'current tax liability' => 'tax_liability',
        'tax payable' => 'tax_liability',
    ];

    /** A186: the statement of profit or loss, for the column of the year before. Label start => line; null = left out. */
    private const array PL_LABELS = [
        'net finance' => null,
        'total comprehensive' => null,
        'other comprehensive' => null,
        'operating profit' => null,
        'operating loss' => null,
        'gross profit' => null,
        'revenue' => 'revenue',
        'turnover' => 'revenue',
        'cost of sales' => 'cost_of_sales',
        'other operating income' => 'other_income',
        'other income' => 'other_income',
        'administration expenses' => 'admin_expenses',
        'administrative expenses' => 'admin_expenses',
        'depreciation' => 'depreciation',
        'finance costs' => 'finance_costs',
        'profit/(loss) before tax' => 'before_tax',
        'profit before tax' => 'before_tax',
        'loss before tax' => 'before_tax',
        '(loss)/profit before tax' => 'before_tax',
        'net profit' => 'profit',
        'net loss' => 'profit',
        'profit/(loss) for the year' => 'profit',
        'tax' => 'tax_expense',
    ];

    private const string NUMBER = '\(?-?\d{1,3}(?:[,.]\d{3})*(?:[.,]\d{1,2})?\)?|-|–';

    /**
     * @return array{year: int|null, values: array<string, int>}|null minor units; null = no statement of financial position in the text
     */
    public static function read(string $text): ?array
    {
        $section = self::section($text, 'statement of financial position', '\bASSETS\b');
        if ($section === null) {
            return null;
        }
        $year = preg_match('/31\s+December\s+(\d{4})/i', substr($section, 0, 300), $m) === 1 ? (int) $m[1] : null;
        $values = [];
        foreach (preg_split('/\R/u', $section) ?: [] as $raw) {
            $row = self::row(trim($raw));
            if ($row === null) {
                continue;
            }
            [$label, $amount] = $row;
            $line = self::line($label);
            if ($line !== null) {
                $values[$line] = ($values[$line] ?? 0) + $amount;
            }
        }

        return $values === [] ? null : ['year' => $year, 'values' => $values];
    }

    /**
     * A186: the statement of profit or loss of the same text – revenue, the costs, profit before tax, tax and the net
     * profit as printed (costs negative).
     *
     * @return array{year: int|null, values: array<string, int>}|null
     */
    public static function profitOrLoss(string $text): ?array
    {
        $section = self::section($text, 'statement of profit or loss', '\bRevenue\b|\bTurnover\b|\bexpenses\b');
        if ($section === null) {
            return null;
        }
        $year = preg_match('/31\s+December\s+(\d{4})/i', substr($section, 0, 300), $m) === 1 ? (int) $m[1] : null;
        $values = [];
        foreach (preg_split('/\R/u', $section) ?: [] as $raw) {
            $row = self::row(trim($raw));
            if ($row === null) {
                continue;
            }
            $label = mb_strtolower(preg_replace('/\s+/u', ' ', $row[0]) ?? $row[0]);
            foreach (self::PL_LABELS as $start => $line) {
                if (str_starts_with($label, $start)) {
                    if ($line !== null && ! isset($values[$line])) {
                        $values[$line] = $row[1];
                    }
                    break;
                }
            }
        }

        return $values === [] ? null : ['year' => $year, 'values' => $values];
    }

    /** From the heading that is followed by its marker (e.g. "ASSETS") to the next statement. */
    private static function section(string $text, string $heading, string $marker): ?string
    {
        if (preg_match_all('/'.$heading.'/i', $text, $all, PREG_OFFSET_CAPTURE) === false) {
            return null;
        }
        foreach ($all[0] as [, $offset]) {
            $rest = substr($text, (int) $offset);
            if (preg_match('/'.$marker.'/', substr($rest, 0, 400)) !== 1) {
                continue;
            }
            $end = preg_match('/\n[^\n]*STATEMENT OF (?!'.strtoupper(substr($heading, 13)).')/', $rest, $m, PREG_OFFSET_CAPTURE, 40) === 1 ? (int) $m[0][1] : strlen($rest);

            return substr($rest, 0, $end);
        }

        return null;
    }

    /** @return array{string, int}|null label and the year-end figure */
    private static function row(string $line): ?array
    {
        if (preg_match('/^(.*?[A-Za-z)\/])\s+((?:(?:'.self::NUMBER.')\s*){1,3})$/u', $line, $m) !== 1) {
            return null;
        }
        preg_match_all('/'.self::NUMBER.'/u', $m[2], $n);
        $figures = $n[0];
        // "Label   13   186,100   -": a small whole number before two figures is the note.
        if (count($figures) === 3 || (count($figures) === 2 && preg_match('/^\d{1,2}$/', $figures[0]) === 1 && preg_match('/^\d{1,2}$/', $figures[1]) !== 1)) {
            array_shift($figures);
        }

        return [trim($m[1]), self::minor($figures[0])];
    }

    private static function line(string $label): ?string
    {
        $label = mb_strtolower(preg_replace('/\s+/u', ' ', $label) ?? $label);
        if (str_starts_with($label, 'total') || str_starts_with($label, 'net ')) {
            return null;
        }
        foreach (self::LABELS as $start => $line) {
            if (str_starts_with($label, $start)) {
                return $line;
            }
        }

        return null;
    }

    /** "186,100" → 18610000, "(35,088)" → -3508800, "1,234.50" → 123450, "-" → 0. */
    public static function minor(string $figure): int
    {
        if (in_array($figure, ['-', '–'], true)) {
            return 0;
        }
        $negative = str_starts_with($figure, '(') || str_starts_with($figure, '-');
        $digits = trim($figure, '()-');
        $cents = 0;
        if (preg_match('/^(.*)[.,](\d{2})$/', $digits, $m) === 1 && ! preg_match('/[.,]\d{3}$/', $digits)) {
            $digits = $m[1];
            $cents = (int) $m[2];
        }
        $whole = (int) preg_replace('/\D/', '', $digits);
        $minor = $whole * 100 + $cents;

        return $negative ? -$minor : $minor;
    }
}
