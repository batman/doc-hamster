<?php

declare(strict_types=1);

use App\Domain\Assistant\AssistantAccess;
use App\Domain\Assistant\Proposal;
use App\Domain\Assistant\ProposalRunner;
use App\Domain\Banking\BankAccount;
use App\Domain\Banking\Transaction;
use App\Domain\Banking\TransactionMatch;
use App\Domain\Documents\Document;
use App\Domain\Documents\Tag;
use App\Domain\Org\CurrentOrg;
use App\Domain\Org\Membership;
use App\Domain\Org\OrgRole;
use App\Domain\Properties\PropertyValues;
use App\Http\Controllers\Assistant\McpTools;
use App\Modules\InstalledModules;
use App\Modules\Manifest;
use App\Modules\ModuleConnections;
use App\Modules\ModuleInstaller;
use App\Modules\ModuleLoader;
use DocHamsterModules\Jahresabschluss\Adjustments;
use DocHamsterModules\Jahresabschluss\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
| Point 74 (A155, A158, A161): the Jahresabschluss module reads a year – lines from Gründe/tags and single choices,
| transfers to own accounts, company receipts paid privately – and its page, PDF and number list answer. Synthetic data.
*/
uses(RefreshDatabase::class)->group('db');

beforeEach(function (): void {
    Storage::fake('local');
    $this->root = sys_get_temp_dir().'/dh-ja-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->root);
    $this->app->instance(InstalledModules::class, new InstalledModules($this->root));
    $this->owner = Membership::factory()->owner()->create();
    app(CurrentOrg::class)->set($this->owner);
    $zipFile = $this->root.'/module.zip';
    $zip = new ZipArchive;
    $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (File::allFiles(base_path('modules/jahresabschluss'), true) as $file) {
        $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
    }
    $zip->close();
    $manifest = Manifest::from(json_decode((string) file_get_contents(base_path('modules/jahresabschluss/dochamster-module.json')), true));
    app(ModuleInstaller::class)->install($manifest, 'batman/doc-hamster#module-jahresabschluss', $manifest->rights, $zipFile);
    app(ModuleLoader::class)->boot();
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('builds the year from bookings, tags, own transfers and privately paid receipts', function (): void {
    $giro = BankAccount::query()->create(['name' => 'Giro', 'currency' => 'EUR', 'iban' => 'DE00 0000 0000 0000 0000 01']);
    $cash = BankAccount::query()->create(['name' => 'Kasse', 'currency' => 'EUR', 'kind' => BankAccount::CASH, 'opening_balance_minor' => 5000]);
    BankAccount::query()->create(['name' => 'Privat', 'currency' => 'EUR', 'kind' => BankAccount::PRIVATE]);
    $booking = static fn (BankAccount $a, string $date, int $amount, array $more = []): Transaction => Transaction::query()->create(
        ['bank_account_id' => $a->id, 'booking_date' => $date, 'amount_minor' => $amount, 'currency' => 'EUR', 'fingerprint' => bin2hex(random_bytes(6))] + $more);

    $booking($giro, '2025-12-30', 100000);
    $sale = $booking($giro, '2026-03-01', 500000, ['counterparty' => 'Kunde Muster', 'balance_minor' => 600000]);
    $rent = $booking($giro, '2026-04-01', -120000, ['counterparty' => 'Vermieter Muster', 'balance_minor' => 480000]);
    $booking($giro, '2026-05-01', -20000, ['counterparty_iban' => 'DE00000000000000000001', 'balance_minor' => 460000]);
    $booking($cash, '2026-05-01', 20000);
    $open = $booking($giro, '2026-06-01', -3000, ['balance_minor' => 457000]);

    $income = Tag::query()->create(['name' => 'Einnahme']);
    $office = Tag::query()->create(['name' => 'Büro']);
    $invoice = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Rechnung 1']);
    $invoice->tags()->attach($income->id);
    TransactionMatch::query()->create(['transaction_id' => $sale->id, 'document_id' => $invoice->id, 'state' => TransactionMatch::CONFIRMED]);
    $lease = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Mietvertrag']);
    $lease->tags()->attach($office->id);
    TransactionMatch::query()->create(['transaction_id' => $rent->id, 'document_id' => $lease->id, 'state' => TransactionMatch::CONFIRMED]);

    $paper = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Papier bar', 'doc_date' => '2026-07-01']);
    $paper->forceFill(['in_receipt_pack' => true])->save();
    $paper->tags()->attach($office->id);
    app(PropertyValues::class)->set($paper, 'invoice_amount', '45,90');
    $unclear = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Ohne Betrag', 'doc_date' => '2026-08-01']);
    $unclear->forceFill(['in_receipt_pack' => true])->save();

    $books = new Books($this->owner->org_id);
    $books->saveRule('tag', $income->id, 'revenue');
    $books->saveRule('tag', $office->id, 'admin_expenses');
    $books->saveOpening(2026, 'share_capital', 105000);
    $books->saveOpening(2026, 'cash:'.$cash->id, 5000);

    $year = $books->year(2026);
    $r = $year['result'];
    expect($r['pl']['revenue'])->toBe(500000)
        ->and($r['pl']['admin_expenses'])->toBe(-127590)
        ->and($r['liabilities']['director'])->toBe(4590)
        ->and($r['assets']['cash'])->toBe(100000 + 5000 + 500000 - 120000 - 3000)
        ->and($r['checks']['unassigned'])->toBe(0)
        ->and(collect($year['rows'])->where('auto', true)->count())->toBe(1)
        ->and($r['checks']['unclear'])->toBe(1)
        ->and($r['checks']['transfers'])->toBe(0)
        ->and($r['checks']['opening'])->toBe(0)
        ->and($r['checks']['cash'])->toBe(0);

    $books->choose($open->id, 'finance_costs');
    $books->choose($unclear->id, Books::NONE);
    $r = $books->year(2026)['result'];
    expect($r['checks'])->toBe(['opening' => 0, 'balance' => 0, 'transfers' => 0, 'unassigned' => 0, 'unclear' => 0, 'cash' => 0, 'rate' => 0])
        ->and($r['before_tax'])->toBe(500000 - 124590 - 3000);

    $this->actingAs($this->owner->user);
    $this->get('/m/jahresabschluss/settings?year=2026')->assertOk()->assertSee('Jahresabschluss 2026');
    $this->get('/m/jahresabschluss/pdf?year=2026')->assertOk()->assertDownload('Financial_statements_2026_draft.pdf');
    expect($this->get('/m/jahresabschluss/numbers?year=2026')->streamedContent())->toContain('Kunde Muster')->toContain('Paid by the director');
    $this->postJson('/m/jahresabschluss/settings/rate', ['rate' => '12,5'])->assertOk()->assertJson(['reload' => true]);
    expect($books->settings()['rate_bp'])->toBe(1250);
});

it('opens the year with last year\'s audited statements and shows it to a role with the right', function (): void {
    BankAccount::query()->create(['name' => 'Giro', 'currency' => 'EUR']);
    $statement = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Financial Statements 2025']);
    $statement->forceFill(['ocr_text' => "STATEMENT OF FINANCIAL POSITION\n31 December 2025\nASSETS\nCash at bank and in hand   15   3,000   -\n".
        "EQUITY AND LIABILITIES\nShare capital   16   1,000   1,000\nRetained earnings   1,500   -\nCurrent tax liabilities   18   500   -\n"])->save();

    // A saved draft of the module itself is never taken, even when it is newer.
    $draft = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Entwurf 2025']);
    $draft->forceFill(['ocr_text' => "A draft computed by docHamster from the bookings and receipts; not audited.\nSTATEMENT OF FINANCIAL POSITION\n31 December 2025\nASSETS\n".
        "Cash at bank and in hand   9,999   -\nEQUITY AND LIABILITIES\nShare capital   7,777   -\n"])->save();

    $books = new Books($this->owner->org_id);
    $year = $books->year(2026);
    expect($year['opening_source'])->toBe('statement')
        ->and($year['opening_document'])->toBe('Financial Statements 2025')
        ->and($year['result']['share_capital'])->toBe(100000)
        ->and($year['result']['liabilities']['tax_liability'])->toBe(50000)
        ->and($year['result']['checks']['opening'])->toBe(0);

    $books->saveOpening(2026, 'share_capital', 200000);
    expect($books->year(2026)['result']['share_capital'])->toBe(200000);

    $role = OrgRole::query()->create(['name' => 'Steuerberater Muster', 'rights' => ['view_all', 'm:jahresabschluss:view']]);
    $advisor = Membership::factory()->create(['org_id' => $this->owner->org_id, 'org_role_id' => $role->id]);
    $this->actingAs($advisor->user);
    $this->get('/m/jahresabschluss?year=2026')->assertOk()->assertSee('Jahresabschluss 2026');
    $this->get('/m/jahresabschluss/settings?year=2026')->assertForbidden();
    $role->update(['rights' => ['view_all']]);
    $this->get('/m/jahresabschluss?year=2026')->assertForbidden();
});

it('asks for payments that may settle last year\'s debts instead of counting them as expenses (point 82)', function (): void {
    $giro = BankAccount::query()->create(['name' => 'Giro', 'currency' => 'EUR']);
    $booking = static fn (string $date, int $amount, array $more = []): Transaction => Transaction::query()->create(
        ['bank_account_id' => $giro->id, 'booking_date' => $date, 'amount_minor' => $amount, 'currency' => 'EUR', 'fingerprint' => bin2hex(random_bytes(6))] + $more);
    $books = new Books($this->owner->org_id);
    $books->saveOpening(2026, 'payables', 300000);
    $books->saveOpening(2026, 'tax_liability', 50000);

    $invoice = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'Rechnung Dezember', 'doc_date' => '2025-12-15']);
    $paid = $booking('2026-05-10', -40000, ['counterparty' => 'Lieferant Muster']);
    TransactionMatch::query()->create(['transaction_id' => $paid->id, 'document_id' => $invoice->id, 'state' => TransactionMatch::CONFIRMED]);
    $early = $booking('2026-01-20', -120000, ['counterparty' => 'Kanzlei Beispiel']);
    $tax = $booking('2026-08-13', -50000, ['counterparty' => 'Beispiel Consulting', 'purpose' => 'Company provisional payment']);
    $later = $booking('2026-06-02', -9900, ['counterparty' => 'Buerobedarf Muster']);

    $lines = collect($books->year(2026)['rows'])->mapWithKeys(static fn (array $r): array => [$r['booking']->id => $r['line']]);
    expect($lines[$paid->id])->toBe('payables')
        ->and($lines[$early->id])->toBeNull()
        ->and($lines[$tax->id])->toBeNull()
        ->and($lines[$later->id])->toBe('admin_expenses')
        ->and($books->year(2026)['rate_bp'])->toBe(Books::DEFAULT_RATE);
});

it('books the depreciation of assets by itself and splits a booking over lines (point 82)', function (): void {
    $giro = BankAccount::query()->create(['name' => 'Giro', 'currency' => 'EUR']);
    $rent = Transaction::query()->create(['bank_account_id' => $giro->id, 'booking_date' => '2026-03-01', 'amount_minor' => -300000, 'currency' => 'EUR',
        'fingerprint' => bin2hex(random_bytes(6)), 'counterparty' => 'Vermieter Muster']);
    $books = new Books($this->owner->org_id);
    $books->saveOpening(2026, 'equipment', 900000);
    $adjust = new Adjustments($this->owner->org_id);
    $adjust->addAsset('Maschine', 900000, 2026, 3);
    $adjust->addSplit($rent->id, 'receivables', 200000);

    $r = $books->year(2026)['result'];
    expect($r['pl']['depreciation'])->toBe(-300000)
        ->and($r['assets']['equipment'])->toBe(600000)
        ->and($r['assets']['receivables'])->toBe(200000)
        ->and($r['pl']['admin_expenses'])->toBe(-100000);
});

it('lets an assistant propose a line and a year-end entry that only "Ja" applies (point 83)', function (): void {
    $giro = BankAccount::query()->create(['name' => 'Giro', 'currency' => 'EUR']);
    $paid = Transaction::query()->create(['bank_account_id' => $giro->id, 'booking_date' => '2026-04-01', 'amount_minor' => -50000, 'currency' => 'EUR',
        'fingerprint' => bin2hex(random_bytes(6)), 'counterparty' => 'Lieferant Muster']);
    $tools = app(ModuleConnections::class)->assistantTools;
    expect(array_keys($tools))->toContain('jahresabschluss_rows', 'jahresabschluss_propose_line', 'jahresabschluss_propose_entry')
        ->and(McpTools::definitions()['jahresabschluss_propose_line'][3])->toBe(AssistantAccess::PROPOSE_MODULES);

    $rows = json_decode(($tools['jahresabschluss_rows']['handler'])(['year' => 2026])[1], true);
    expect($rows['bookings'][0]['transaction_id'])->toBe($paid->id)->and($rows['bookings'][0]['line'])->toBe('admin_expenses');
    expect(($tools['jahresabschluss_propose_line']['handler'])(['year' => 2026, 'transaction_id' => $paid->id, 'line' => 'payables', 'reason' => 'Rechnung vom Vorjahr.'])[0])->toBeFalse()
        ->and(($tools['jahresabschluss_propose_entry']['handler'])(['year' => 2026, 'text' => 'Kaution', 'amount' => '200.00', 'debit' => 'revenue', 'credit' => 'payables', 'reason' => 'x'])[0])->toBeFalse()
        ->and(($tools['jahresabschluss_propose_line']['handler'])(['transaction_id' => 'nope', 'line' => 'payables', 'reason' => 'x'])[0])->toBeTrue();

    $books = new Books($this->owner->org_id);
    expect(collect($books->year(2026)['rows'])->first()['line'])->toBe('admin_expenses')->and($books->entries(2026))->toBe([]);
    $this->actingAs($this->owner->user);
    foreach (Proposal::query()->oldest()->get() as $proposal) {
        app(ProposalRunner::class)->accept($proposal);
    }
    expect(collect($books->year(2026)['rows'])->first()['line'])->toBe('payables')
        ->and($books->entries(2026))->toHaveCount(1)
        ->and((int) $books->entries(2026)[0]->amount_minor)->toBe(20000);
});
