<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\Journal;
use App\Models\LedgerAccount;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerAccountService;
use App\Services\Accounting\LedgerReportService;
use App\Services\Dashboard\FoundationModulesService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Asia/Makassar'));
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->mi = Unit::factory()->create(['code' => 'MI']);
    $this->ra = Unit::factory()->create(['code' => 'RA']);
    $boxes = app(CashBoxService::class);
    $this->cash = $boxes->defaultFor($this->mi->id, 'cash');
    $this->bank = $boxes->defaultFor($this->mi->id, 'bank');
    $this->raBank = $boxes->defaultFor($this->ra->id, 'bank');

    $grant = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Hibah', 'direction' => 'in', 'is_active' => true]);
    app(CashLedgerService::class)->record([
        'unit_id' => $this->mi->id, 'entry_date' => '2026-12-01', 'cash_account_id' => $grant->id,
        'amount' => 10_000_000, 'cash_box_id' => $this->bank->id, 'description' => 'Hibah masuk',
    ], $this->treasurer);
});

function ledgerAccount(Unit $unit, string $code, string $name, string $type): LedgerAccount
{
    return LedgerAccount::query()->create(['unit_id' => $unit->id, 'code' => $code, 'name' => $name, 'type' => $type, 'is_active' => true]);
}

/** @param array<int, array{0: int, 1: int, 2: int}> $lines [akun, debit, kredit] */
function manualJournal(object $t, Unit $unit, string $date, array $lines, string $text = 'Jurnal'): Journal
{
    return app(JournalService::class)->create($unit->id, $date, $text, array_map(
        fn (array $l): array => ['ledger_account_id' => $l[0], 'debit' => $l[1], 'credit' => $l[2], 'memo' => null], $lines,
    ), $t->treasurer);
}

/** Skenario klien: biaya, pinjaman, piutang antar unit, aset, dan bayar hutang lewat jurnal manual. */
function clientJournals(object $t): void
{
    $cost = ledgerAccount($t->mi, '5-801', 'Biaya Operasional MI', 'expense');
    $loan = ledgerAccount($t->mi, '2-801', 'Pinjaman Pembangunan', 'liability');
    $due = ledgerAccount($t->mi, '1-801', 'Piutang Unit RA', 'asset');
    $asset = ledgerAccount($t->mi, '1-802', 'Inventaris', 'asset');
    $raDebt = ledgerAccount($t->ra, '2-801', 'Utang ke MI', 'liability');
    $bank = $t->bank->ledger_account_id;

    manualJournal($t, $t->mi, '2026-11-10', [[$cost->id, 1_000_000, 0], [$bank, 0, 1_000_000]], 'Bayar listrik');
    manualJournal($t, $t->mi, '2026-12-05', [[$bank, 5_000_000, 0], [$loan->id, 0, 5_000_000]], 'Terima pinjaman');
    manualJournal($t, $t->mi, '2026-12-06', [[$due->id, 700_000, 0], [$bank, 0, 700_000]], 'Pinjamkan ke RA');
    manualJournal($t, $t->ra, '2026-12-06', [[$t->raBank->ledger_account_id, 700_000, 0], [$raDebt->id, 0, 700_000]], 'Terima dari MI');
    manualJournal($t, $t->mi, '2026-12-07', [[$asset->id, 2_000_000, 0], [$bank, 0, 2_000_000]], 'Beli AC');
    manualJournal($t, $t->mi, '2026-12-08', [[$loan->id, 400_000, 0], [$bank, 0, 400_000]], 'Cicil pinjaman');
    manualJournal($t, $t->mi, '2026-12-09', [[$t->cash->ledger_account_id, 300_000, 0], [$bank, 0, 300_000]], 'Tambah kas tunai');
}

function summaryFor(?Unit $unit, ?string $start, string $end): array
{
    return app(FoundationModulesService::class)->cash($unit, $start === null ? null : CarbonImmutable::parse($start), CarbonImmutable::parse($end)->endOfDay());
}

/** Saldo akun rekening kas menurut Neraca. */
function sheetCash(Unit $unit, string $date): int
{
    $codes = LedgerAccount::query()->whereIn('id', CashBox::query()->where('unit_id', $unit->id)->pluck('ledger_account_id'))->pluck('code')->all();

    return (int) collect(app(LedgerReportService::class)->balanceSheet($unit->id, $date)['assets'])->whereIn('code', $codes)->sum('amount');
}

test('beranda menghitung jurnal manual per kelompok dan saldonya sama dengan Neraca', function (): void {
    clientJournals($this);
    $s = summaryFor(null, null, '2026-12-20');

    expect($s['in'])->toMatchArray(['total' => 15_700_000, 'loan' => 5_700_000, 'other' => 10_000_000])
        ->and($s['out'])->toMatchArray(['total' => 4_100_000, 'operational' => 1_000_000, 'asset' => 2_000_000, 'receivable' => 700_000, 'debt' => 400_000])
        ->and($s['transfer_total'])->toBe(300_000)
        ->and($s['balance'])->toBe(11_600_000)
        ->and($s['balance'])->toBe(sheetCash($this->mi, '2026-12-20') + sheetCash($this->ra, '2026-12-20'))
        ->and(array_sum(array_column($s['cash_boxes'], 'balance')))->toBe($s['balance'])
        ->and(array_sum(array_column($s['by_unit'], 'balance')))->toBe($s['balance'])
        ->and(array_sum(array_column($s['by_unit'], 'in')))->toBe($s['in']['total'])
        ->and(array_sum(array_column($s['by_unit'], 'out')))->toBe($s['out']['total']);

    $boxes = collect($s['cash_boxes'])->keyBy('id');
    expect($boxes[$this->cash->id])->toMatchArray(['in' => 0, 'transfer_in' => 300_000, 'balance' => 300_000])
        ->and($boxes[$this->bank->id])->toMatchArray(['in' => 15_000_000, 'out' => 4_100_000, 'transfer_out' => 300_000, 'balance' => 10_600_000]);

    // Rekening Kas dan pengaman Pindah Dana memakai saldo yang sama.
    $balances = app(CashBoxService::class)->balancesByUnit();
    foreach ($boxes as $id => $box) {
        expect($balances[$id] ?? 0)->toBe($box['balance'])->and(app(CashLedgerService::class)->cashBoxBalance($id))->toBe($box['balance']);
    }
});

test('periode memisahkan saldo awal, dan rata-rata keluar hanya biaya operasional', function (): void {
    clientJournals($this);
    $s = summaryFor($this->mi, '2026-12-01', '2026-12-31');
    $bank = collect($s['cash_boxes'])->firstWhere('id', $this->bank->id);

    expect($s['out']['operational'])->toBe(0)
        ->and($bank['opening'])->toBe(-1_000_000)
        ->and($s['balance'])->toBe(10_900_000)
        ->and($s['avg_monthly_out'])->toBe(333_333);

    $monthly = collect(app(FoundationModulesService::class)->monthly($this->mi, 2026))->keyBy('month');
    expect($monthly[11]['out'])->toBe(1_000_000)->and($monthly[12]['in'])->toBe(15_000_000)->and($monthly[12]['out'])->toBe(3_100_000);
});

test('jurnal yang dibalik saling meniadakan, tidak menambah kas masuk', function (): void {
    $cost = ledgerAccount($this->mi, '5-801', 'Biaya', 'expense');
    $j = manualJournal($this, $this->mi, '2026-12-02', [[$cost->id, 900_000, 0], [$this->bank->ledger_account_id, 0, 900_000]]);
    app(JournalService::class)->reverse($j, 'Salah', $this->treasurer);
    $s = summaryFor($this->mi, null, '2026-12-20');

    expect($s['in']['total'])->toBe(10_000_000)->and($s['out']['total'])->toBe(0)->and($s['balance'])->toBe(10_000_000);
});

test('jurnal campuran hanya menghitung uang yang benar-benar bergerak', function (): void {
    $cost = ledgerAccount($this->mi, '5-801', 'Biaya', 'expense');
    $debt = ledgerAccount($this->mi, '2-801', 'Hutang toko', 'liability');
    // Belanja 100rb: 60rb tunai, 40rb hutang. Kas keluar 60rb.
    manualJournal($this, $this->mi, '2026-12-02', [[$cost->id, 100_000, 0], [$this->bank->ledger_account_id, 0, 60_000], [$debt->id, 0, 40_000]]);
    // Debit dan kredit rekening yang sama tidak menggerakkan kas.
    manualJournal($this, $this->mi, '2026-12-02', [[$this->bank->ledger_account_id, 450_000, 0], [$this->bank->ledger_account_id, 0, 450_000]]);
    $s = summaryFor($this->mi, null, '2026-12-20');

    expect($s['out']['total'])->toBe(60_000)->and($s['in']['total'])->toBe(10_000_000)
        ->and($s['transfer_total'])->toBe(0)->and($s['balance'])->toBe(9_940_000);
});

test('tanggal jurnal masa depan ditolak saat catat dan edit', function (): void {
    $cost = ledgerAccount($this->mi, '5-801', 'Biaya', 'expense');
    $payload = fn (string $date): array => [
        'unit_id' => $this->mi->id, 'entry_date' => $date, 'description' => 'Belanja', 'reason' => 'Perbaiki',
        'lines' => [['ledger_account_id' => $cost->id, 'debit' => 1_000, 'credit' => 0], ['ledger_account_id' => $this->bank->ledger_account_id, 'debit' => 0, 'credit' => 1_000]],
    ];
    $this->actingAs($this->treasurer)->post(route('admin.journals.store'), $payload('2026-12-21'))->assertSessionHasErrors('entry_date');
    $this->actingAs($this->treasurer)->post(route('admin.journals.store'), $payload('2026-12-20'))->assertSessionHasNoErrors();
    $journal = Journal::query()->sole();
    $this->actingAs($this->treasurer)->put(route('admin.journals.update', $journal), $payload('2926-07-16'))->assertSessionHasErrors('entry_date');
    expect(Journal::query()->count())->toBe(1);
});

test('jurnal lama bertahun salah belum dihitung, dan setelah diedit saldo langsung benar', function (): void {
    $cost = ledgerAccount($this->mi, '5-801', 'Biaya', 'expense');
    $j = manualJournal($this, $this->mi, '2026-07-16', [[$cost->id, 1_500_000, 0], [$this->bank->ledger_account_id, 0, 1_500_000]], 'Perubahan akta');
    Journal::query()->whereKey($j->id)->update(['entry_date' => '2926-07-16']);
    expect(summaryFor($this->mi, null, '2026-12-20')['balance'])->toBe(10_000_000);

    app(JournalService::class)->amend($j->fresh(), '2026-07-16', 'Perubahan akta', [
        ['ledger_account_id' => $cost->id, 'debit' => 1_500_000, 'credit' => 0, 'memo' => null],
        ['ledger_account_id' => $this->bank->ledger_account_id, 'debit' => 0, 'credit' => 1_500_000, 'memo' => null],
    ], 'Tahun salah', $this->treasurer);

    expect(summaryFor($this->mi, null, '2026-12-20')['balance'])->toBe(8_500_000)
        ->and(sheetCash($this->mi, '2026-12-20'))->toBe(8_500_000)
        ->and(Journal::query()->where('reverses_journal_id', $j->id)->sole()->entry_date->toDateString())->toBe('2926-07-16');
});

test('Buku Kas menampilkan baris jurnal dengan saldo berjalan yang sama dengan total saldo', function (): void {
    clientJournals($this);
    $this->actingAs($this->treasurer)->get(route('admin.cash-book.index', ['unit' => $this->mi->id, 'period' => 'all']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('cashSummary.balance', 10_900_000)->where('summary.closing', 10_900_000)
        ->has('rows.data', 8)->where('rows.data.7.running', 10_900_000)
        ->where('rows.data.0.origin', 'journal')->where('rows.data.0.account', '5-801 · Biaya Operasional MI')->where('rows.data.0.can_reverse', false)
        ->where('rows.data.1.origin', 'entry'));

    // Saldo awal periode dan saringan kas.
    $this->actingAs($this->treasurer)->get(route('admin.cash-book.index', ['unit' => $this->mi->id, 'period' => 'this_month', 'box' => 'cash']))
        ->assertInertia(fn (Assert $page) => $page->where('summary.closing', 300_000)->has('rows.data', 1));
    $this->actingAs($this->treasurer)->get(route('admin.cash-book.index', ['unit' => $this->mi->id, 'period' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page->where('summary.opening', -1_000_000)->where('summary.closing', 10_900_000));
    $this->actingAs($this->treasurer)->get(route('admin.cash-book.pdf', ['period' => 'all']))->assertOk();
    $this->actingAs($this->treasurer)->get(route('admin.cash-book.excel', ['period' => 'all']))->assertOk();
});

test('saldo berjalan tetap benar di halaman kedua', function (): void {
    $cost = ledgerAccount($this->mi, '5-801', 'Biaya', 'expense');
    foreach (range(1, 55) as $i) {
        manualJournal($this, $this->mi, '2026-12-02', [[$cost->id, 1_000 + $i, 0], [$this->bank->ledger_account_id, 0, 1_000 + $i]]);
    }
    $closing = 10_000_000 - 55 * 1_000 - 55 * 56 / 2;
    $this->actingAs($this->treasurer)->get(route('admin.cash-book.index', ['unit' => $this->mi->id, 'period' => 'this_month', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 6)->where('rows.data.5.running', $closing)->where('summary.closing', $closing));
});

test('Laporan Arus Kas berakhir pada saldo yang sama', function (): void {
    clientJournals($this);
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.cashflow', ['period' => 'this_month']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', ['opening' => -1_000_000, 'in' => 15_700_000, 'out' => 3_100_000, 'closing' => 11_600_000]));
});

test('Laporan Arus Kas mengelompokkan operasi, investasi, dan pendanaan seperti format klien', function (): void {
    clientJournals($this);
    $bank = $this->bank->ledger_account_id;
    $build = ledgerAccount($this->mi, '5-802', 'Biaya Pembangunan MI', 'expense');
    $tools = ledgerAccount($this->mi, '5-803', 'Biaya Peralatan MI', 'expense');
    manualJournal($this, $this->mi, '2026-12-10', [[$build->id, 500_000, 0], [$bank, 0, 500_000]]);
    manualJournal($this, $this->mi, '2026-12-11', [[$tools->id, 900_000, 0], [$bank, 0, 900_000]]);
    // Kode lebih kecil, tetapi lain-lain tetap di akhir.
    $misc = ledgerAccount($this->mi, '5-104', 'Beban Lain-lain Uji', 'expense');
    manualJournal($this, $this->mi, '2026-12-11', [[$misc->id, 50_000, 0], [$bank, 0, 50_000]]);
    // Uang kembali mengurangi beban, bukan penerimaan.
    manualJournal($this, $this->mi, '2026-12-12', [[$bank, 200_000, 0], [$tools->id, 0, 200_000]]);

    $rows = null;
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.cashflow', ['unit' => $this->mi->id]))
        ->assertOk()->assertInertia(function (Assert $page) use (&$rows): void {
            $rows = $page->toArray()['props']['rows'];
            $page->where('periodTitle', 'Untuk Tahun yang Berakhir pada 31 Desember 2026')->where('column', '2026');
        });

    expect(array_map(fn (array $r): array => [$r['no'], $r['label'], $r['amount']], $rows))->toBe([
        [null, 'A. ARUS KAS DARI AKTIVITAS OPERASI', null],
        [1, 'Hibah', 10_000_000],
        [null, 'Jumlah penerimaan operasi', 10_000_000],
        [1, 'Biaya Operasional MI', -1_000_000],
        [2, 'Beban Lain-lain Uji', -50_000],
        [3, 'Piutang Unit RA', -700_000],
        [null, 'Jumlah pengeluaran operasi', -1_750_000],
        [null, 'Kas neto dari aktivitas operasi', 8_250_000],
        [null, 'B. ARUS KAS DARI AKTIVITAS INVESTASI', null],
        [1, 'Pembelian aset · Inventaris', -2_000_000],
        [2, 'Biaya Pembangunan MI', -500_000],
        [3, 'Biaya Peralatan MI', -700_000],
        [null, 'Kas neto dari aktivitas investasi', -3_200_000],
        [null, 'C. ARUS KAS DARI AKTIVITAS PENDANAAN', null],
        [1, 'Pinjaman Pembangunan', 5_000_000],
        [2, 'Pengembalian pinjaman · Pinjaman Pembangunan', -400_000],
        [null, 'Kas neto dari aktivitas pendanaan', 4_600_000],
        [null, 'D. KENAIKAN / PENURUNAN KAS', null],
        [null, 'Kenaikan/(penurunan) kas dan setara kas', 9_650_000],
        [null, 'Saldo kas dan setara kas awal tahun', 0],
        [null, 'SALDO KAS DAN SETARA KAS AKHIR TAHUN', 9_650_000],
    ])->and($rows[20]['amount'])->toBe(sheetCash($this->mi, '2026-12-20'));

    foreach (['pdf', 'excel'] as $format) {
        foreach ([$this->mi->id, null] as $unit) {
            $this->get(route('admin.reports.finance.cashflow', ['unit' => $unit, 'export' => $format]))->assertOk();
        }
    }
});

test('entri Buku Kas dan jurnal manual pada akun yang sama menjadi satu baris Laporan Arus Kas', function (): void {
    $grant = CashAccount::query()->where('name', 'Hibah')->sole();
    app(LedgerAccountService::class)->ensureCashAccountLedger($grant);
    $grant->refresh();
    manualJournal($this, $this->mi, '2026-12-02', [[$this->bank->ledger_account_id, 250_000, 0], [$grant->ledger_account_id, 0, 250_000]]);

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.cashflow', ['unit' => $this->mi->id, 'period' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page->where('rows.1.label', 'Hibah')->where('rows.1.amount', 10_250_000)
            ->where('rows.2.label', 'Jumlah penerimaan operasi')->where('column', 'Jumlah')
            ->where('periodTitle', 'Untuk Periode 1 Desember 2026 s.d. 20 Desember 2026'));
});

test('rekening yang dipakai jurnal tidak bisa dihapus dan Pindah Dana mengikuti saldo sebenarnya', function (): void {
    $boxes = app(CashBoxService::class);
    $loanBox = $boxes->create(['unit_id' => $this->mi->id, 'kind' => 'bank', 'name' => 'Bank Pinjaman', 'is_active' => true, 'is_default' => false], $this->treasurer);
    $loan = ledgerAccount($this->mi, '2-801', 'Pinjaman', 'liability');
    manualJournal($this, $this->mi, '2026-12-02', [[$loanBox->ledger_account_id, 500_000, 0], [$loan->id, 0, 500_000]]);

    expect(fn () => $boxes->delete($loanBox, $this->treasurer))->toThrow(ValidationException::class);

    $ledger = app(CashLedgerService::class);
    expect(fn () => $ledger->transfer($loanBox, $this->bank, 500_001, '2026-12-20', 'Pindah', $this->treasurer))->toThrow(ValidationException::class);
    $ledger->transfer($loanBox, $this->bank, 500_000, '2026-12-20', 'Pindah', $this->treasurer);
    expect($ledger->cashBoxBalance($loanBox->id))->toBe(0);
});
