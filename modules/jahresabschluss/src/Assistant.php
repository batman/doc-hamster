<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

use App\Domain\Documents\Document;
use App\Domain\Org\CurrentOrg;
use App\Domain\Properties\PropertyValues;
use App\Modules\ModuleContext;

/**
 * Point 83 (A183, F36): the assistant helps with the year – it reads the bookings with their lines and proposes a line
 * for a booking or receipt, or a year-end entry (Abschlussbuchung). Nothing changes until the owner says "Ja" under
 * Vorschläge; docHamster itself still has no AI (D-019).
 */
final class Assistant
{
    private const int PER_PAGE = 150;

    public static function register(ModuleContext $context): void
    {
        $year = ['type' => 'integer', 'minimum' => 2000, 'maximum' => 2100, 'description' => 'The financial year (default: last year).'];
        $reason = ['type' => 'string', 'description' => 'Why – one or two sentences the person reads on the tile.'];
        $sure = ['type' => 'boolean', 'description' => 'true = you are sure; false = a guess the person should look at.'];
        $lines = 'Lines: '.implode(', ', array_map(static fn (string $l): string => $l.' = '.Lines::english($l), Lines::BOOKABLE)).'.';

        $context->assistantTool('rows', 'Jahresabschluss: bookings and their lines',
            'The year\'s bookings of the company accounts with the line of the financial statements each is on (line null = not decided: '
            .'docHamster asks, e.g. a payment that may settle last year\'s debts), whether docHamster put it there by itself (auto), the linked documents, '
            .'the receipts paid privately, the year-end entries, the opening balances and the result. 150 bookings per page. '.$lines,
            ['type' => 'object', 'properties' => ['year' => $year, 'only_open' => ['type' => 'boolean', 'description' => 'Only bookings put on a line by docHamster itself or not decided.'],
                'page' => ['type' => 'integer', 'minimum' => 1]], 'additionalProperties' => false],
            false, static fn (array $args): array => [false, self::json(self::rows($context, $args))]);

        $context->assistantTool('propose_line', 'Jahresabschluss: propose a line',
            'Proposes the line of the financial statements for one booking (transaction_id) or one receipt paid privately (document_id). '
            .'Look at the booking and its documents first (get_transaction, get_document). '.$lines,
            ['type' => 'object', 'properties' => ['year' => $year, 'transaction_id' => ['type' => 'string'], 'document_id' => ['type' => 'string'],
                'line' => ['type' => 'string', 'enum' => Lines::BOOKABLE], 'reason' => $reason, 'sure' => $sure], 'required' => ['line', 'reason'], 'additionalProperties' => false],
            true, static fn (array $args): array => self::proposeLine($context, $args));

        $context->assistantTool('propose_entry', 'Jahresabschluss: propose a year-end entry',
            'Proposes a year-end entry for what has no booking: e.g. a deposit received that is a liability (debit revenue, credit payables), '
            .'depreciation (debit depreciation, credit equipment), an accrual, the tax of the year. Amount as a decimal string in the year\'s currency.',
            ['type' => 'object', 'properties' => ['year' => $year, 'text' => ['type' => 'string', 'description' => 'What it is (at most 200 characters).'],
                'amount' => ['type' => 'string', 'description' => 'e.g. "1250.00"'], 'debit' => ['type' => 'string', 'enum' => Lines::ENTRY],
                'credit' => ['type' => 'string', 'enum' => Lines::ENTRY], 'reason' => $reason, 'sure' => $sure],
                'required' => ['year', 'text', 'amount', 'debit', 'credit', 'reason'], 'additionalProperties' => false],
            true, static fn (array $args): array => self::proposeEntry($context, $args));

        $name = static fn (string $line): string => (string) __('m-jahresabschluss::texts.lines.'.$line);
        $context->proposalKind('ja_line', (string) __('m-jahresabschluss::texts.kind_line'), (string) __('m-jahresabschluss::texts.tile_line'), 'calculator',
            static fn (array $p): array => [
                ['label' => (string) __('m-jahresabschluss::texts.label_line'), 'text' => $name((string) ($p['line'] ?? ''))],
                ['label' => (string) __('m-jahresabschluss::texts.label_year'), 'text' => (string) ($p['year'] ?? '')],
            ],
            static function (array $p) use ($context): string {
                $id = (string) ($p['transaction_id'] ?? $p['document_id'] ?? '');
                if (! in_array($p['line'] ?? null, Lines::BOOKABLE, true) || ! self::exists($context, $p)) {
                    throw new \RuntimeException((string) __('m-jahresabschluss::texts.proposal_gone'));
                }
                (new Books(app(CurrentOrg::class)->id()))->choose($id, (string) $p['line']);

                return (string) __('m-jahresabschluss::texts.line_taken');
            });
        $context->proposalKind('ja_entry', (string) __('m-jahresabschluss::texts.entries'), (string) __('m-jahresabschluss::texts.tile_entry'), 'calculator',
            static fn (array $p): array => [
                ['label' => (string) __('m-jahresabschluss::texts.entry_text'), 'text' => (string) ($p['text'] ?? '')],
                ['label' => (string) __('m-jahresabschluss::texts.amount'), 'text' => Report::amount((int) ($p['amount_minor'] ?? 0))],
                ['label' => (string) __('m-jahresabschluss::texts.label_sides'), 'text' => $name((string) ($p['debit'] ?? '')).' / '.$name((string) ($p['credit'] ?? ''))],
                ['label' => (string) __('m-jahresabschluss::texts.label_year'), 'text' => (string) ($p['year'] ?? '')],
            ],
            static function (array $p): string {
                $org = app(CurrentOrg::class)->id();
                [$year, $amount, $debit, $credit, $text] = [(int) ($p['year'] ?? 0), (int) ($p['amount_minor'] ?? 0), (string) ($p['debit'] ?? ''), (string) ($p['credit'] ?? ''), (string) ($p['text'] ?? '')];
                if ($amount <= 0 || $debit === $credit || ! in_array($debit, Lines::ENTRY, true) || ! in_array($credit, Lines::ENTRY, true)) {
                    throw new \RuntimeException((string) __('m-jahresabschluss::texts.proposal_gone'));
                }
                // Taken over twice (proposed again after a "Ja") it is still one entry.
                foreach ((new Books($org))->entries($year) as $e) {
                    if ((int) $e->amount_minor === $amount && $e->debit === $debit && $e->credit === $credit && $e->text === $text) {
                        return (string) __('m-jahresabschluss::texts.entry_there');
                    }
                }
                (new Adjustments($org))->addEntry($year, $text, $amount, $debit, $credit);

                return (string) __('m-jahresabschluss::texts.entry_taken');
            });
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function rows(ModuleContext $context, array $args): array
    {
        $year = self::year($args);
        $data = (new Books(app(CurrentOrg::class)->id()))->year($year);
        $rows = array_values(array_filter($data['rows'], static fn (array $r): bool => ($args['only_open'] ?? false) !== true || $r['auto'] || $r['line'] === null));
        $page = max(1, (int) ($args['page'] ?? 1));
        $r = $data['result'];
        $splits = (new Adjustments(app(CurrentOrg::class)->id()))->splits();

        return [
            'year' => $year, 'currency' => $data['currency'], 'tax_rate_percent' => $data['rate_bp'] / 100,
            'opening' => ['source' => $data['opening_source'], 'document' => $data['opening_document'], 'values_minor' => $data['openings']],
            'result' => ['revenue' => $r['pl']['revenue'], 'before_tax' => $r['before_tax'], 'profit' => $r['profit'], 'checks' => $r['checks']],
            'bookings' => array_map(static fn (array $row): array => [
                'transaction_id' => $row['booking']->id, 'date' => $row['booking']->booking_date->format('Y-m-d'), 'amount_minor' => $row['booking']->amount_minor,
                'counterparty' => $row['booking']->counterparty, 'purpose' => $row['booking']->purpose, 'line' => $row['line'], 'auto' => $row['auto'],
                'split_minor' => array_map(static fn (object $p): array => ['line' => $p->line, 'amount_minor' => (int) $p->amount_minor], $splits[$row['booking']->id] ?? []),
                'documents' => self::documents($row['documents']),
            ], array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE)),
            'next_page' => count($rows) > $page * self::PER_PAGE ? $page + 1 : null,
            'receipts_paid_privately' => array_map(static fn (array $row): array => ['document_id' => $row['document']->id, 'title' => $row['document']->title,
                'date' => $row['document']->doc_date?->format('Y-m-d'), 'amount_minor' => $row['amount'], 'line' => $row['line']], $data['receipts']),
            'year_end_entries' => array_map(static fn (object $e): array => ['text' => $e->text, 'amount_minor' => (int) $e->amount_minor, 'debit' => $e->debit, 'credit' => $e->credit],
                (new Books(app(CurrentOrg::class)->id()))->entries($year)),
            'depreciation' => $data['depreciation'],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{bool, string}
     */
    private static function proposeLine(ModuleContext $context, array $args): array
    {
        $payload = array_filter(['transaction_id' => self::text($args, 'transaction_id'), 'document_id' => self::text($args, 'document_id')], static fn (string $v): bool => $v !== '');
        if (count($payload) !== 1) {
            return [true, 'Name exactly one: transaction_id or document_id.'];
        }
        if (! in_array($args['line'] ?? null, Lines::BOOKABLE, true)) {
            return [true, 'Unknown line.'];
        }
        if (! self::exists($context, $payload)) {
            return [true, 'There is no such booking or document.'];
        }

        return self::filed($context->propose('ja_line', [...$payload, 'line' => (string) $args['line'], 'year' => (string) self::year($args)], self::text($args, 'reason'), self::sure($args)));
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{bool, string}
     */
    private static function proposeEntry(ModuleContext $context, array $args): array
    {
        $parsed = PropertyValues::parseAmount(str_replace(',', '.', self::text($args, 'amount')));
        $amount = $parsed === null ? 0 : abs($parsed[0]);
        $debit = self::text($args, 'debit');
        $credit = self::text($args, 'credit');
        if ($amount <= 0) {
            return [true, 'The amount must be greater than 0.'];
        }
        if ($debit === $credit || ! in_array($debit, Lines::ENTRY, true) || ! in_array($credit, Lines::ENTRY, true)) {
            return [true, 'Debit and credit must be two different lines of the list.'];
        }

        return self::filed($context->propose('ja_entry', ['year' => (string) self::year($args), 'text' => mb_substr(self::text($args, 'text'), 0, 200),
            'amount_minor' => (string) $amount, 'debit' => $debit, 'credit' => $credit], self::text($args, 'reason'), self::sure($args)));
    }

    /** @return list<array{id: string, title: string}> */
    private static function documents(mixed $documents): array
    {
        $out = [];
        foreach (is_iterable($documents) ? $documents : [] as $d) {
            if ($d instanceof Document) {
                $out[] = ['id' => (string) $d->id, 'title' => (string) $d->title];
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $p */
    private static function exists(ModuleContext $context, array $p): bool
    {
        return is_string($p['transaction_id'] ?? null)
            ? $context->bookings()->whereKey($p['transaction_id'])->exists()
            : is_string($p['document_id'] ?? null) && $context->documents()->whereKey($p['document_id'])->exists();
    }

    /**
     * @param  array{string, bool}  $filed
     * @return array{bool, string}
     */
    private static function filed(array $filed): array
    {
        return [false, self::json(['proposal_id' => $filed[0], 'new' => $filed[1],
            'message' => $filed[1] ? 'Filed – the person decides under Vorschläge.' : 'Already filed – it is waiting under Vorschläge.'])];
    }

    /** @param  array<string, mixed>  $args */
    private static function year(array $args): int
    {
        return max(2000, min(2100, is_int($args['year'] ?? null) ? $args['year'] : (int) now()->format('Y') - 1));
    }

    /** @param  array<string, mixed>  $args */
    private static function text(array $args, string $key): string
    {
        return is_scalar($args[$key] ?? null) ? trim((string) $args[$key]) : '';
    }

    /** @param  array<string, mixed>  $args */
    private static function sure(array $args): ?bool
    {
        return is_bool($args['sure'] ?? null) ? $args['sure'] : null;
    }

    /** @param  array<mixed>  $data */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
