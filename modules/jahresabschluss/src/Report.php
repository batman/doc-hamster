<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

use App\Domain\ReceiptPack\Pdf\PdfCanvas;
use App\Domain\ReceiptPack\Pdf\PdfWriter;

/**
 * Point 74 (A159): the draft financial statements as a PDF, in English and laid out like a small company's statements –
 * statement of profit or loss, financial position, changes in equity, cash flows, then the checks. Every figure comes
 * from the Ledger; nothing here computes.
 */
final class Report
{
    private const float LEFT = 56.0;

    private const float RIGHT = 539.0;

    /** "12,345.67"; a negative amount in brackets "(1,234.56)", as statements show it. */
    public static function amount(int $minor): string
    {
        $text = number_format(abs($minor) / 100, 2, '.', ',');

        return $minor < 0 ? '('.$text.')' : $text;
    }

    /** @param  array<string, mixed>  $r */
    public static function pdf(string $path, string $company, int $year, string $currency, array $r): void
    {
        $writer = new PdfWriter($path);
        $end = '31 December '.$year;

        $c = self::page($company, 'Draft financial statements for the year ended '.$end);
        $y = 150.0;
        foreach (['Statement of profit or loss', 'Statement of financial position', 'Statement of changes in equity', 'Statement of cash flows', 'Checks'] as $i => $title) {
            $c->text(self::LEFT, $y, ($i + 1).'.  '.$title, 11);
            $y += 20;
        }
        $c->text(self::LEFT, $y + 20, 'Amounts in '.$currency.'. A draft computed by docHamster from the bookings and receipts; not audited.', 9, false, PdfCanvas::MUTED);
        $writer->page($c);

        $c = self::page($company, 'Statement of profit or loss for the year ended '.$end);
        $y = 130.0;
        $pl = $r['pl'];
        $y = self::row($c, $y, 'Revenue', $pl['revenue']);
        $y = self::row($c, $y, 'Cost of sales', $pl['cost_of_sales']);
        $y = self::row($c, $y, 'Gross profit', $r['gross_profit'], true);
        foreach (['other_income', 'admin_expenses', 'depreciation', 'finance_costs'] as $line) {
            $y = self::row($c, $y, Lines::english($line), $pl[$line]);
        }
        $open = $r['not_assigned'];
        foreach (['in' => 'Not yet assigned (money in)', 'out' => 'Not yet assigned (money out)'] as $side => $label) {
            $y = $open[$side] !== 0 ? self::row($c, $y, $label, $open[$side]) : $y;
        }
        $y = self::row($c, $y, 'Profit/(loss) before tax', $r['before_tax'], true);
        $y = self::row($c, $y, 'Tax'.($r['tax_estimated'] > 0 ? ' (estimate)' : ''), $pl['tax_expense']);
        $y = self::row($c, $y, 'Net profit/(loss) for the year', $r['profit'], true, true);
        if ($r['checks']['unassigned'] > 0) {
            $c->text(self::LEFT, $y + 10, $r['checks']['unassigned'].' bookings are not assigned yet: the profit leaves them out.', 9.5, true, PdfCanvas::RED);
        }
        $writer->page($c);

        $c = self::page($company, 'Statement of financial position as at '.$end);
        $y = 130.0;
        $c->text(self::LEFT, $y, 'ASSETS', 9.5, true);
        $y += 18;
        foreach ($r['assets'] as $line => $value) {
            $y = $value !== 0 ? self::row($c, $y, Lines::english($line), $value) : $y;
        }
        $y = self::row($c, $y, 'Total assets', $r['total_assets'], true, true) + 10;
        $c->text(self::LEFT, $y, 'EQUITY AND LIABILITIES', 9.5, true);
        $y += 18;
        $y = self::row($c, $y, 'Share capital', $r['share_capital']);
        $y = self::row($c, $y, 'Retained earnings', $r['equity_changes']['closing']);
        $y = self::row($c, $y, 'Total equity', $r['total_equity'], true);
        foreach ($r['liabilities'] as $line => $value) {
            $y = $value !== 0 ? self::row($c, $y, Lines::english($line), $value) : $y;
        }
        $y = self::row($c, $y, 'Total liabilities', $r['total_liabilities'], true);
        self::row($c, $y, 'Total equity and liabilities', $r['total_equity_liabilities'], true, true);
        $writer->page($c);

        $c = self::page($company, 'Statement of changes in equity for the year ended '.$end);
        $y = 130.0;
        $e = $r['equity_changes'];
        $y = self::row($c, $y, 'Retained earnings at 1 January '.$year, $e['opening']);
        $y = self::row($c, $y, 'Net profit/(loss) for the year', $e['profit']);
        $y = self::row($c, $y, 'Dividends', $e['dividends']);
        $y = self::row($c, $y, 'Retained earnings at '.$end, $e['closing'], true, true) + 10;
        self::row($c, $y, 'Share capital at '.$end, $r['share_capital']);
        $writer->page($c);

        $c = self::page($company, 'Statement of cash flows for the year ended '.$end);
        $y = 130.0;
        $f = $r['cash_flow'];
        $y = self::row($c, $y, 'Net cash from operating activities', $f['operating']);
        $y = self::row($c, $y, 'Net cash used in investing activities', $f['investing']);
        $y = self::row($c, $y, 'Net cash from financing activities', $f['financing']);
        if ($f['unassigned'] !== 0) {
            $y = self::row($c, $y, 'Not yet assigned', $f['unassigned']);
        }
        $y = self::row($c, $y, 'Net change in cash', $f['change'], true);
        $y = self::row($c, $y, 'Cash at 1 January '.$year, $f['opening']);
        self::row($c, $y, 'Cash at '.$end, $f['closing'], true, true);
        $writer->page($c);

        $c = self::page($company, 'Checks');
        $y = 130.0;
        $k = $r['checks'];
        foreach ([
            ['The opening balances balance', $k['opening'] === 0],
            ['The statement of financial position balances', $k['balance'] === 0],
            ['Transfers between own accounts net to nil', $k['transfers'] === 0],
            ['Cash agrees with the bank balances', $k['cash'] === 0],
            ['Every booking has a line ('.$k['unassigned'].' open)', $k['unassigned'] === 0],
            ['Every company receipt paid privately is clear ('.$k['unclear'].' open)', $k['unclear'] === 0],
            ['A tax rate is set for the year', ($k['rate'] ?? 0) === 0],
        ] as [$text, $ok]) {
            $c->mark(self::LEFT, $y, $ok);
            $c->text(self::LEFT + 18, $y, $text, 10, false, $ok ? PdfCanvas::BLACK : PdfCanvas::RED);
            $y += 20;
        }
        if ($r['tax_estimated'] > 0) {
            $c->text(self::LEFT, $y + 14, 'Tax is an estimate: (profit before tax + expenses not deductible: '.self::amount($r['non_deductible']).') x the rate. Still to pay: '.$currency.' '.self::amount($r['tax_due']).'.', 9, false, PdfCanvas::MUTED);
        }
        $writer->page($c);
        $writer->finish();
    }

    private static function page(string $company, string $title): PdfCanvas
    {
        $c = new PdfCanvas;
        $c->text(self::LEFT, 60, $company, 9, true, PdfCanvas::MUTED);
        $c->text(self::LEFT, 90, $title, 14, true);
        $c->line(self::LEFT, 104, self::RIGHT, 104);

        return $c;
    }

    private static function row(PdfCanvas $c, float $y, string $label, int $minor, bool $bold = false, bool $double = false): float
    {
        if ($bold) {
            $c->line(self::RIGHT - 110, $y - 12, self::RIGHT, $y - 12, 0.6, PdfCanvas::BLACK);
        }
        $c->text(self::LEFT, $y, $label, 10, $bold);
        $c->textRight(self::RIGHT, $y, self::amount($minor), 10, $bold);
        if ($double) {
            $c->line(self::RIGHT - 110, $y + 4, self::RIGHT, $y + 4, 0.6, PdfCanvas::BLACK);
            $c->line(self::RIGHT - 110, $y + 6, self::RIGHT, $y + 6, 0.6, PdfCanvas::BLACK);
        }

        return $y + ($bold ? 24 : 18);
    }
}
