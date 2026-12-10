<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

use App\Domain\Banking\BankAccount;
use App\Domain\Banking\NoReceiptReason;
use App\Domain\Banking\Transaction;
use App\Domain\Banking\TransactionMatch;
use App\Domain\Documents\Document;
use App\Domain\Documents\Tag;
use App\Domain\Properties\DocumentProperty;
use App\Modules\ModuleRuntime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Point 74: reads one year of the organisation for the Ledger – the bookings of the company accounts (business and
 * Kasse, never private ones) with their line, the company receipts paid privately (A161: "Ins Belegpaket" and no
 * booking), the opening balances and year-end entries – and keeps the module's own settings.
 * A booking's line: chosen for it → its Grund ("kein Beleg nötig") → a transfer to an own account → the first tag of
 * its linked receipts that has a line → the other side of an own transfer → by itself (A169): a bank fee or interest
 * = finance costs, an own transfer, money in = revenue, money out = administration expenses ("auto", to look through).
 * A receipt's line: chosen for it → its first tag with a line → administration expenses; "none" = not the company's.
 * Point 78: "nicht abzugsfähig" per Grund/tag or per booking (A170), a tax rate per year (A171), and the opening
 * balances carried over from the module's own closing of the year before when none are entered (A172).
 */
final class Books
{
    public const NONE = 'none';

    public const DEFAULT_RATE = 1500;

    /** A181: a payment out that may settle last year's tax – asked, never taken as an expense by itself. */
    private const TAX_WORDS = '/\b(tax|provisional|vat|steuer|φόρ\w*|tfa)\b/iu';

    public function __construct(public readonly string $orgId) {}

    /** @return array{rate_bp: int, currency: string} */
    public function settings(): array
    {
        $row = DB::table('m_jahresabschluss_settings')->where('org_id', $this->orgId)->first();

        // Point 82 (A180): Cyprus corporation tax, 15 % from 2026, until the owner sets another rate.
        return ['rate_bp' => (int) ($row->rate_bp ?? self::DEFAULT_RATE), 'currency' => (string) ($row->currency ?? 'EUR')];
    }

    /** @param  array{rate_bp?: int, currency?: string}  $values */
    public function saveSettings(array $values): void
    {
        DB::table('m_jahresabschluss_settings')->updateOrInsert(['org_id' => $this->orgId], $values + ['updated_at' => now(), 'created_at' => now()]);
    }

    /** A171: the rate of that year, else the general one. */
    public function rate(int $year): int
    {
        $rate = DB::table('m_jahresabschluss_rates')->where('org_id', $this->orgId)->where('year', $year)->value('rate_bp');

        return $rate === null ? $this->settings()['rate_bp'] : (int) $rate;
    }

    public function saveRate(int $year, int $rateBp): void
    {
        DB::table('m_jahresabschluss_rates')->updateOrInsert(['org_id' => $this->orgId, 'year' => $year], ['rate_bp' => $rateBp]);
    }

    /**
     * A170: what is ticked "nicht abzugsfähig" – rules ("tag:<id>", "reason:<id>") and single bookings or receipts.
     *
     * @return array<string, true>
     */
    public function nonDeductible(): array
    {
        $keys = DB::table('m_jahresabschluss_rules')->where('org_id', $this->orgId)->where('nondeductible', true)->get()
            ->map(static fn (object $r): string => $r->kind.':'.$r->source_id)->all();
        $ids = DB::table('m_jahresabschluss_choices')->where('org_id', $this->orgId)->where('nondeductible', true)->pluck('subject_id')->map(static fn ($i): string => (string) $i)->all();

        return array_fill_keys([...$keys, ...$ids], true);
    }

    public function markRule(string $kind, string $sourceId, bool $on): void
    {
        DB::table('m_jahresabschluss_rules')->where(['org_id' => $this->orgId, 'kind' => $kind, 'source_id' => $sourceId])->update(['nondeductible' => $on]);
    }

    /** Ticks a single booking or receipt; it keeps the line it has now. */
    public function mark(string $subjectId, string $line, bool $on): void
    {
        DB::table('m_jahresabschluss_choices')->updateOrInsert(['org_id' => $this->orgId, 'subject_id' => $subjectId], ['line' => $line, 'nondeductible' => $on]);
    }

    /** @return array<string, string> "tag:<id>" / "reason:<id>" => line */
    public function rules(): array
    {
        return DB::table('m_jahresabschluss_rules')->where('org_id', $this->orgId)->get()
            ->mapWithKeys(static fn (object $r): array => [$r->kind.':'.$r->source_id => (string) $r->line])->all();
    }

    public function saveRule(string $kind, string $sourceId, ?string $line): void
    {
        $key = ['org_id' => $this->orgId, 'kind' => $kind, 'source_id' => $sourceId];
        $line === null ? DB::table('m_jahresabschluss_rules')->where($key)->delete() : DB::table('m_jahresabschluss_rules')->updateOrInsert($key, ['line' => $line]);
    }

    /** @return array<string, string> booking or document id => line */
    public function choices(): array
    {
        return DB::table('m_jahresabschluss_choices')->where('org_id', $this->orgId)->pluck('line', 'subject_id')->map(static fn ($l): string => (string) $l)->all();
    }

    public function choose(string $subjectId, ?string $line): void
    {
        $key = ['org_id' => $this->orgId, 'subject_id' => $subjectId];
        $line === null ? DB::table('m_jahresabschluss_choices')->where($key)->delete() : DB::table('m_jahresabschluss_choices')->updateOrInsert($key, ['line' => $line]);
    }

    /** @return array<string, int> */
    public function openings(int $year): array
    {
        return DB::table('m_jahresabschluss_openings')->where('org_id', $this->orgId)->where('year', $year)->pluck('amount_minor', 'line')->map(static fn ($a): int => (int) $a)->all();
    }

    public function saveOpening(int $year, string $line, ?int $amount): void
    {
        $key = ['org_id' => $this->orgId, 'year' => $year, 'line' => $line];
        $amount === null ? DB::table('m_jahresabschluss_openings')->where($key)->delete() : DB::table('m_jahresabschluss_openings')->updateOrInsert($key, ['amount_minor' => $amount]);
    }

    /** @return list<object{id: string, text: string, amount_minor: int, debit: string, credit: string}> */
    public function entries(int $year): array
    {
        /** @var list<object{id: string, text: string, amount_minor: int, debit: string, credit: string}> */
        return DB::table('m_jahresabschluss_entries')->where('org_id', $this->orgId)->where('year', $year)->orderBy('created_at')->get()->all();
    }

    /** @return iterable<BankAccount> the company's accounts: business and Kasse */
    public function accounts(): iterable
    {
        return BankAccount::query()->where('kind', '!=', BankAccount::PRIVATE)->orderByRaw("kind = 'cash'")->orderBy('name')->get();
    }

    /** @return array<string, string> */
    public function tags(): array
    {
        return Tag::query()->orderBy('name')->pluck('name', 'id')->map(static fn ($n): string => (string) $n)->all();
    }

    /** @return array<string, string> */
    public function reasons(): array
    {
        return NoReceiptReason::query()->orderBy('sort')->pluck('name', 'id')->map(static fn ($n): string => (string) $n)->all();
    }

    /**
     * The opening balances of a year: what was entered wins line by line; the rest comes from the audited statements of
     * the year before in docHamster (A173, read by StatementReader), else from the module's own closing of the year
     * before (A172) as long as there are bookings that far back.
     *
     * @return array{values: array<string, int>, source: string, document: string|null, cash: int|null, pl: array<string, int>|null}
     */
    public function opening(int $year, int $depth = 0): array
    {
        $stored = $this->openings($year);
        $statement = $this->statement($year - 1);
        if ($statement !== null) {
            return ['values' => array_merge($statement['values'], $stored), 'source' => 'statement', 'document' => $statement['title'], 'cash' => $statement['cash'], 'pl' => $statement['pl']];
        }
        $own = array_filter($stored, static fn (string $key): bool => ! str_starts_with($key, 'cash:'), ARRAY_FILTER_USE_KEY);
        $first = ModuleRuntime::context('jahresabschluss')->bookings()->whereIn('bank_account_id', collect($this->accounts())->pluck('id')->all())->min('booking_date');
        if ($own !== [] || $depth >= 25 || $first === null || (int) substr((string) $first, 0, 4) >= $year) {
            return ['values' => $stored, 'source' => 'entered', 'document' => null, 'cash' => null, 'pl' => null];
        }
        $before = $this->year($year - 1, $depth + 1)['result'];
        $values = [];
        foreach (['equipment', 'receivables', 'prepayments'] as $line) {
            $values[$line] = $before['assets'][$line];
        }
        foreach (['payables', 'accruals', 'director', 'tax_liability'] as $line) {
            $values[$line] = $before['liabilities'][$line];
        }
        $values['share_capital'] = $before['share_capital'];
        $values['retained_earnings'] = $before['equity_changes']['closing'];
        foreach ($before['cash_accounts'] as $account => $cash) {
            $values['cash:'.$account] = $cash['computed'];
        }

        $pl = [...$before['pl'], 'before_tax' => $before['before_tax'], 'profit' => $before['profit']];

        return ['values' => array_merge($values, $stored), 'source' => 'carried', 'document' => null, 'cash' => null, 'pl' => $pl];
    }

    /**
     * A173: the newest document with the statement of financial position at 31 December of that year. Its cash goes to
     * the one company account when there is only one.
     *
     * @return array{values: array<string, int>, title: string, cash: int|null, pl: array<string, int>|null}|null
     */
    public function statement(int $year): ?array
    {
        $documents = ModuleRuntime::context('jahresabschluss')->documents()
            ->where('ocr_text', 'like', '%tatement of financial position%')->where('ocr_text', 'like', '%31 December '.$year.'%')
            // Only the advisor's statements: a saved draft of this module (it says so on its first page) is never read.
            ->where('ocr_text', 'not like', '%computed by docHamster%')
            ->latest()->limit(10)->get(['id', 'title', 'ocr_text']);
        foreach ($documents as $document) {
            $read = StatementReader::read((string) $document->getAttribute('ocr_text'));
            if ($read === null || $read['year'] !== $year) {
                continue;
            }
            $values = $read['values'];
            $cash = $values['cash'] ?? null;
            unset($values['cash']);
            $accounts = collect($this->accounts());
            if ($cash !== null && $accounts->count() === 1) {
                $values['cash:'.$accounts->first()?->id] = $cash;
            }
            // A186: the advisor's profit and loss of that year, for the column of the year before.
            $pl = StatementReader::profitOrLoss((string) $document->getAttribute('ocr_text'));

            return ['values' => $values, 'title' => $document->title, 'cash' => $cash, 'pl' => ($pl['year'] ?? null) === $year ? $pl['values'] : null];
        }

        return null;
    }

    /**
     * Everything the Ledger needs for one year, plus the lists the page and the number list show.
     *
     * @return array<string, mixed>
     */
    public function year(int $year, int $depth = 0): array
    {
        $from = Carbon::parse(sprintf('%04d-01-01', $year))->startOfDay();
        $to = $from->copy()->endOfYear();
        $settings = $this->settings();
        $rules = $this->rules();
        $choices = $this->choices();
        $opening = $this->opening($year, $depth);
        $openings = $opening['values'];
        $nd = $this->nonDeductible();
        $accounts = collect($this->accounts());
        $ids = $accounts->pluck('id')->all();
        $ownIbans = $accounts->pluck('iban')->filter()->map(static fn ($i): string => strtoupper(str_replace(' ', '', (string) $i)))->all();
        $bookingsQuery = ModuleRuntime::context('jahresabschluss')->bookings();

        $cashOpening = [];
        $bankClosing = [];
        foreach ($accounts as $account) {
            $before = (int) (clone $bookingsQuery)->where('bank_account_id', $account->id)->where('booking_date', '<', $from->toDateString())->sum('amount_minor');
            $cashOpening[$account->id] = $openings['cash:'.$account->id] ?? (($account->kind === BankAccount::CASH ? $account->opening_balance_minor : 0) + $before);
            $last = (clone $bookingsQuery)->where('bank_account_id', $account->id)->whereBetween('booking_date', [$from->toDateString(), $to->toDateString()])
                ->whereNotNull('balance_minor')->orderByDesc('booking_date')->orderByDesc('booked_time')->orderByDesc('id')->value('balance_minor');
            $bankClosing[$account->id] = $last === null ? null : (int) $last;
        }

        $transactions = (clone $bookingsQuery)->whereIn('bank_account_id', $ids)->whereBetween('booking_date', [$from->toDateString(), $to->toDateString()])
            ->with(['matches' => static fn ($q) => $q->where('state', TransactionMatch::CONFIRMED)->with('document.tags')])
            ->orderBy('booking_date')->orderBy('id')->get();
        $bookings = [];
        $rows = [];
        $foreign = [];
        foreach ($transactions as $t) {
            /** @var Transaction $t */
            if ($t->currency !== $settings['currency']) {
                $foreign[] = $t;

                continue;
            }
            $documents = $t->matches->map(static fn (TransactionMatch $m): Document => $m->document)->values();
            $line = $choices[$t->id] ?? null;
            $line ??= $t->no_receipt_reason_id !== null ? ($rules['reason:'.$t->no_receipt_reason_id] ?? null) : null;
            $iban = strtoupper(str_replace(' ', '', (string) $t->counterparty_iban));
            $line ??= $iban !== '' && in_array($iban, $ownIbans, true) ? 'transfer' : null;
            $tagIds = $documents->flatMap(static fn (Document $d) => $d->tags->pluck('id'))->all();
            $line ??= self::tagLine($tagIds, $rules);
            $flag = isset($nd[$t->id]) || isset($nd['reason:'.$t->no_receipt_reason_id]) || array_filter($tagIds, static fn ($id): bool => isset($nd['tag:'.$id])) !== [];
            $rows[] = ['booking' => $t, 'line' => $line === self::NONE ? null : $line, 'documents' => $documents, 'auto' => false, 'nd' => $flag];
        }
        $rows = self::pairTransfers($rows);
        // A181: what the company still owed at the start of the year (last year's statements) – a payment that may settle
        // it is asked (no line by itself) instead of counted as a new expense.
        $owed = ['payables' => ($openings['payables'] ?? 0) + ($openings['accruals'] ?? 0) > 0, 'tax' => ($openings['tax_liability'] ?? 0) > 0,
            'from' => $from, 'creditors' => ($openings['payables'] ?? 0) > 0 ? $this->creditors($year - 1) : []];
        foreach ($rows as $i => $row) {
            if ($row['line'] === null) {
                $rows[$i]['line'] = self::byItself($row['booking'], $row['documents'], $owed);
                $rows[$i]['auto'] = true;
            }
        }
        // A185: a booking split over lines – each part on its line (with the booking's sign), the rest on the booking's line.
        $adjust = new Adjustments($this->orgId);
        $splits = $adjust->splits();
        $bookings = [];
        foreach ($rows as $row) {
            $b = $row['booking'];
            $sign = $b->amount_minor < 0 ? -1 : 1;
            $rest = $b->amount_minor;
            foreach ($splits[$b->id] ?? [] as $part) {
                $bookings[] = ['account' => $b->bank_account_id, 'amount' => $sign * (int) $part->amount_minor, 'line' => (string) $part->line, 'nd' => false];
                $rest -= $sign * (int) $part->amount_minor;
            }
            if ($rest !== 0 || ! isset($splits[$b->id])) {
                $bookings[] = ['account' => $b->bank_account_id, 'amount' => $rest, 'line' => $row['line'], 'nd' => $row['nd']];
            }
        }

        $private = [];
        $receipts = [];
        $documents = ModuleRuntime::context('jahresabschluss')->documents()->where('in_receipt_pack', true)
            ->whereBetween('doc_date', [$from->toDateString(), $to->toDateString()])
            ->whereDoesntHave('matches', static fn ($q) => $q->where('state', TransactionMatch::CONFIRMED))
            ->with(['tags', 'properties.property'])->orderBy('doc_date')->get();
        foreach ($documents as $d) {
            /** @var Document $d */
            $tagIds = $d->tags->pluck('id')->all();
            $line = $choices[$d->id] ?? self::tagLine($tagIds, $rules) ?? 'admin_expenses';
            if ($line === self::NONE) {
                continue;
            }
            $flag = isset($nd[$d->id]) || array_filter($tagIds, static fn ($id): bool => isset($nd['tag:'.$id])) !== [];
            $amount = $d->properties->first(static fn (DocumentProperty $p): bool => $p->property->key === 'invoice_amount' && $p->value_int !== null && ($p->currency ?? $settings['currency']) === $settings['currency']);
            $minor = $amount === null ? null : abs((int) $amount->value_int);
            $line = $minor === null ? null : $line;
            $private[] = ['amount' => $minor ?? 0, 'line' => $line, 'nd' => $flag];
            $receipts[] = ['document' => $d, 'amount' => $minor, 'line' => $line, 'nd' => $flag];
        }

        $entries = array_map(static fn (object $e): array => ['amount' => (int) $e->amount_minor, 'debit' => (string) $e->debit, 'credit' => (string) $e->credit], $this->entries($year));
        // A184: the depreciation of the assets with a useful life.
        $depreciation = $adjust->depreciation($year);
        array_push($entries, ...array_map(static fn (array $d): array => ['amount' => $d['amount'], 'debit' => $d['debit'], 'credit' => $d['credit']], $depreciation));
        $rate = $this->rate($year);
        $result = Ledger::compute($openings, $cashOpening, $bookings, $private, $entries, $rate, $bankClosing);
        // A180: without a tax rate the tax would silently be 0 – a red check instead.
        $result['checks']['rate'] = $rate > 0 ? 0 : 1;

        // A186: the column of the year before – the advisor's figures where docHamster has their statements.
        $prior = $openings === [] && $opening['pl'] === null ? [] : Prior::build($openings, $opening['cash'] ?? array_sum($cashOpening), $opening['pl']);

        return ['result' => $result, 'prior' => $prior, 'depreciation' => $depreciation, 'splits' => $splits, 'rate_bp' => $rate, 'opening_source' => $opening['source'], 'opening_document' => $opening['document'], 'openings' => $openings, 'rows' => $rows, 'receipts' => $receipts, 'foreign' => $foreign, 'accounts' => $accounts, 'currency' => $settings['currency']];
    }

    /** A169: the line of a booking nobody gave one – to look through on the page. */
    /**
     * A169, A181: the line a booking gets by itself, or null where it may settle last year's debts and is asked instead:
     * a payment for invoices of last year settles the payables; a payment that reads like tax, one to a sender of last
     * year's unpaid invoices, or one in the first three months without an invoice of this year is asked.
     *
     * @param  iterable<Document>  $documents
     * @param  array{payables: bool, tax: bool, from: Carbon, creditors: list<string>}  $owed
     */
    private static function byItself(Transaction $booking, iterable $documents, array $owed): ?string
    {
        if ($booking->nature() === 'fee') {
            return 'finance_costs';
        }
        if ($booking->nature() === 'own') {
            return 'transfer';
        }
        if ($booking->amount_minor >= 0) {
            return 'revenue';
        }
        $dates = collect($documents)->map(static fn (Document $d): ?Carbon => $d->doc_date);
        if ($owed['payables'] && $dates->isNotEmpty() && $dates->every(static fn (?Carbon $d): bool => $d !== null && $d->lt($owed['from']))) {
            return 'payables';
        }
        $words = $booking->counterparty.' '.$booking->purpose;
        if ($owed['tax'] && preg_match(self::TAX_WORDS, $words) === 1) {
            return null;
        }
        if ($owed['payables']) {
            $name = self::name((string) $booking->counterparty) ?: self::name((string) $booking->purpose);
            foreach ($owed['creditors'] as $creditor) {
                if ($name !== '' && (str_starts_with($creditor, substr($name, 0, 10)) || str_contains($name, substr($creditor, 0, 10)))) {
                    return null;
                }
            }
            $thisYear = $dates->contains(static fn (?Carbon $d): bool => $d !== null && $d->gte($owed['from']));
            if (! $thisYear && Carbon::parse($booking->booking_date)->lt($owed['from']->copy()->addMonths(3))) {
                return null;
            }
        }

        return 'admin_expenses';
    }

    /** Letters and digits only, lower case – "AGP Audit & Consulting" and "agp audit consulting serv" meet. */
    private static function name(string $text): string
    {
        $text = (string) preg_replace('/^(an|von|to|from)\s+/iu', '', trim($text));

        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text));
    }

    /**
     * A181: the senders of last year's invoices no booking of last year paid – the company may still owe them.
     *
     * @return list<string>
     */
    private function creditors(int $year): array
    {
        $names = ModuleRuntime::context('jahresabschluss')->documents()->whereYear('doc_date', $year)
            ->whereDoesntHave('matches', static fn ($q) => $q->where('state', TransactionMatch::CONFIRMED)
                ->whereHas('transaction', static fn ($t) => $t->whereYear('booking_date', '<=', $year)))
            ->with('properties.property')->limit(500)->get()
            ->map(static fn (Document $d): string => self::name((string) $d->properties->first(static fn (DocumentProperty $p): bool => $p->property->key === 'sender')?->value_text))
            ->filter(static fn (string $n): bool => strlen($n) >= 6)->unique()->all();

        return array_values(array_map('strval', $names));
    }

    /**
     * The other side of a transfer between own accounts (e.g. cash taken from the bank into the Kasse): a booking without a
     * line, on the same day, with the opposite amount, on another own account than a booking that is a transfer.
     *
     * @param  list<array{booking: Transaction, line: string|null, documents: mixed, auto: bool, nd: bool}>  $rows
     * @return list<array{booking: Transaction, line: string|null, documents: mixed, auto: bool, nd: bool}>
     */
    private static function pairTransfers(array $rows): array
    {
        $used = [];
        foreach ($rows as $i => $row) {
            if ($row['line'] !== null) {
                continue;
            }
            $b = $row['booking'];
            foreach ($rows as $j => $other) {
                $o = $other['booking'];
                if ($other['line'] === 'transfer' && ! isset($used[$j]) && $o->bank_account_id !== $b->bank_account_id
                    && $o->amount_minor === -$b->amount_minor && $o->booking_date->isSameDay($b->booking_date)) {
                    $rows[$i]['line'] = 'transfer';
                    $used[$j] = true;
                    break;
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<mixed>  $tagIds
     * @param  array<string, string>  $rules
     */
    private static function tagLine(array $tagIds, array $rules): ?string
    {
        foreach ($tagIds as $id) {
            if (isset($rules['tag:'.$id])) {
                return $rules['tag:'.$id];
            }
        }

        return null;
    }
}
