<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss\Http;

use App\Domain\Org\CurrentOrg;
use App\Domain\Properties\PropertyValues;
use App\Modules\ModuleRuntime;
use DocHamsterModules\Jahresabschluss\Books;
use DocHamsterModules\Jahresabschluss\Lines;
use DocHamsterModules\Jahresabschluss\Report;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Point 74: Einstellungen → Module → Jahresabschluss – the year's draft statements at any time (preview), the open
 * points, and everything that decides them: lines for Gründe/tags, single bookings and receipts, opening balances,
 * year-end entries and the tax rate. Every change saves at once and draws the page again. Only the owner.
 * Point 77: whoever has the role right "Jahresabschluss ansehen" opens it from the main menu – to look and download.
 */
final class StatementsController
{
    public function show(Request $request, CurrentOrg $org): View
    {
        $books = self::books($org);
        $year = self::year($request);

        return ViewFactory::file(ViewFactory::getFinder()->find('m-jahresabschluss::settings'), [
            'year' => $year,
            'data' => $books->year($year),
            'settings' => $books->settings(),
            'rules' => $books->rules(),
            'marked' => $books->nonDeductible(),
            'tags' => $books->tags(),
            'reasons' => $books->reasons(),
            'entries' => $books->entries($year),
            'nav' => 'm.jahresabschluss.settings',
        ]);
    }

    /** Point 77: the read-only window from the main menu. */
    public function view(Request $request, CurrentOrg $org): View
    {
        $books = self::reader($org);
        $year = self::year($request);

        return ViewFactory::file(ViewFactory::getFinder()->find('m-jahresabschluss::window'), [
            'year' => $year,
            'data' => $books->year($year),
            'nav' => 'm.jahresabschluss.view',
        ]);
    }

    /** A170: "nicht abzugsfähig" for a Grund/tag or for one booking or receipt. */
    public function mark(Request $request, CurrentOrg $org): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(['tag', 'reason'])],
            'subject_id' => ['required', 'string', 'size:26'],
            'line' => ['nullable', Rule::in(Lines::BOOKABLE)],
        ]);
        $books = self::books($org);
        $id = strtolower((string) $data['subject_id']);
        if (isset($data['kind'])) {
            $books->markRule((string) $data['kind'], $id, $request->boolean('nd'));
        } else {
            $books->mark($id, (string) ($data['line'] ?? 'admin_expenses'), $request->boolean('nd'));
        }

        return self::saved($request);
    }

    public function settings(Request $request, CurrentOrg $org): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['rate' => ['nullable', 'string', 'max:10'], 'currency' => ['nullable', 'string', 'size:3'], 'year' => ['nullable', 'integer', 'between:2000,2100']]);
        $books = self::books($org);
        if (array_key_exists('rate', $data)) {
            $rate = str_replace(',', '.', trim((string) $data['rate']));
            abort_unless($rate === '' || (is_numeric($rate) && (float) $rate >= 0 && (float) $rate <= 100), 422);
            $bp = (int) round((float) $rate * 100);
            // A171: the rate of the year shown; without a year it is the general one.
            isset($data['year']) ? $books->saveRate((int) $data['year'], $bp) : $books->saveSettings(['rate_bp' => $bp]);
        }
        if (isset($data['currency'])) {
            $books->saveSettings(['currency' => strtoupper((string) $data['currency'])]);
        }

        return self::saved($request);
    }

    public function rule(Request $request, CurrentOrg $org): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['tag', 'reason'])],
            'source_id' => ['required', 'string', 'size:26'],
            'line' => ['nullable', Rule::in([...Lines::BOOKABLE, Books::NONE])],
        ]);
        self::books($org)->saveRule((string) $data['kind'], strtolower((string) $data['source_id']), ($data['line'] ?? '') === '' ? null : (string) $data['line']);

        return self::saved($request);
    }

    public function choose(Request $request, CurrentOrg $org): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'subject_id' => ['required', 'string', 'size:26'],
            'line' => ['nullable', Rule::in([...Lines::BOOKABLE, Books::NONE])],
        ]);
        self::books($org)->choose(strtolower((string) $data['subject_id']), ($data['line'] ?? '') === '' ? null : (string) $data['line']);

        return self::saved($request);
    }

    public function opening(Request $request, CurrentOrg $org): JsonResponse|RedirectResponse
    {
        $books = self::books($org);
        $accounts = collect($books->accounts())->map(static fn ($a): string => 'cash:'.$a->id)->all();
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'line' => ['required', Rule::in([...Lines::OPENING, ...$accounts])],
            'amount' => ['nullable', 'string', 'max:30'],
        ]);
        $books->saveOpening((int) $data['year'], (string) $data['line'], self::minor((string) ($data['amount'] ?? '')));

        return self::saved($request);
    }

    public function entry(Request $request, CurrentOrg $org): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'text' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'string', 'max:30'],
            'debit' => ['required', Rule::in(Lines::ENTRY)],
            'credit' => ['required', Rule::in(Lines::ENTRY), 'different:debit'],
        ]);
        $amount = self::minor((string) $data['amount']);
        if ($amount === null || $amount <= 0) {
            return back()->withErrors(['amount' => __('m-jahresabschluss::texts.amount_invalid')])->withInput();
        }
        DB::table('m_jahresabschluss_entries')->insert([
            'id' => strtolower((string) Str::ulid()), 'org_id' => $org->id(), 'year' => (int) $data['year'], 'text' => (string) $data['text'],
            'amount_minor' => $amount, 'debit' => (string) $data['debit'], 'credit' => (string) $data['credit'], 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('m.jahresabschluss.settings', ['year' => $data['year']])->with('status', __('m-jahresabschluss::texts.saved'));
    }

    public function forget(Request $request, string $id, CurrentOrg $org): RedirectResponse
    {
        self::books($org);
        $year = DB::table('m_jahresabschluss_entries')->where('org_id', $org->id())->where('id', $id)->value('year');
        DB::table('m_jahresabschluss_entries')->where('org_id', $org->id())->where('id', $id)->delete();

        return redirect()->route('m.jahresabschluss.settings', ['year' => $year ?? self::year($request)])->with('status', __('m-jahresabschluss::texts.entry_removed'));
    }

    public function pdf(Request $request, CurrentOrg $org): Response
    {
        $books = self::reader($org);
        $year = self::year($request);
        $data = $books->year($year);
        $path = tempnam(sys_get_temp_dir(), 'fs');
        Report::pdf((string) $path, $org->organization()->name, $year, $data['currency'], $data['result']);

        return response()->download((string) $path, 'Financial_statements_'.$year.'_draft.pdf', ['Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }

    /** A159: the number list – every booking and receipt with its line and the receipts behind it. */
    public function csv(Request $request, CurrentOrg $org): StreamedResponse
    {
        $data = self::reader($org)->year($year = self::year($request));
        $accounts = $data['accounts']->pluck('name', 'id')->all();

        return response()->streamDownload(static function () use ($data, $accounts): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Account', 'Counterparty', 'Purpose', 'Amount', 'Currency', 'Line', 'Assigned', 'Not deductible', 'Receipts', 'Receipt ids'], ';');
            foreach ($data['rows'] as $row) {
                $b = $row['booking'];
                fputcsv($out, [
                    $b->booking_date->format('Y-m-d'), $accounts[$b->bank_account_id] ?? '', self::cell((string) $b->counterparty), self::cell((string) $b->purpose),
                    number_format($b->amount_minor / 100, 2, '.', ''), $b->currency, $row['line'] !== null ? Lines::english($row['line']) : 'NOT ASSIGNED',
                    $row['auto'] ? 'automatically' : 'by hand', $row['nd'] ? 'yes' : '',
                    self::cell($row['documents']->pluck('title')->implode(' | ')), $row['documents']->pluck('id')->implode(' '),
                ], ';');
            }
            foreach ($data['receipts'] as $row) {
                $d = $row['document'];
                fputcsv($out, [
                    $d->doc_date?->format('Y-m-d') ?? '', 'Paid by the director', '', '', $row['amount'] === null ? '' : number_format(-$row['amount'] / 100, 2, '.', ''),
                    $data['currency'], $row['line'] !== null ? Lines::english($row['line']) : 'UNCLEAR', 'by hand', $row['nd'] ? 'yes' : '', self::cell($d->title), $d->id,
                ], ';');
            }
            fclose($out);
        }, 'Financial_statements_'.$year.'_numbers.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private static function books(CurrentOrg $org): Books
    {
        abort_unless(Gate::allows('modules.manage'), 403);

        return new Books($org->id());
    }

    private static function reader(CurrentOrg $org): Books
    {
        abort_unless(ModuleRuntime::context('jahresabschluss')->can('view'), 403);

        return new Books($org->id());
    }

    private static function year(Request $request): int
    {
        $year = (int) $request->integer('year', (int) now()->format('Y') - 1);

        return max(2000, min(2100, $year));
    }

    /** "1.234,56" → 123456; empty → null. */
    private static function minor(string $raw): ?int
    {
        if (trim($raw) === '') {
            return null;
        }
        $parsed = PropertyValues::parseAmount($raw);

        return $parsed === null ? null : $parsed[0];
    }

    /** A CSV cell never starts a formula. */
    private static function cell(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    private static function saved(Request $request): JsonResponse|RedirectResponse
    {
        $message = (string) __('m-jahresabschluss::texts.saved');

        return $request->wantsJson() ? response()->json(['message' => $message, 'reload' => true]) : back()->with('status', $message);
    }
}
