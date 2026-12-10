<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Models\CashAccount;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\LedgerAccount;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerAccountService;
use App\Services\Accounting\LedgerReportService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use App\Services\Wallet\WalletService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->admin->givePermissionTo(PermEnum::CashBookManage->value);

    app(FeatureFlags::class)->update([
        Feature::CashBook->value => true,
        Feature::Billing->value => true,
        Feature::Wallet->value => true,
    ], $this->admin);

    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);

    $this->miTreasurer = User::factory()->create();
    $this->miTreasurer->assignRole(Role::Treasurer->value);
    $this->miTreasurer->givePermissionTo(PermEnum::CashBookManage->value);
    StaffProfile::query()->create(['user_id' => $this->miTreasurer->id, 'unit_id' => $this->mi->id]);

    $this->raTreasurer = User::factory()->create();
    $this->raTreasurer->assignRole(Role::Treasurer->value);
    $this->raTreasurer->givePermissionTo(PermEnum::CashBookManage->value);
    StaffProfile::query()->create(['user_id' => $this->raTreasurer->id, 'unit_id' => $this->ra->id]);

    $this->today = now('Asia/Makassar')->toDateString();
});

it('menampilkan semua sumber Buku Kas dan jurnal manual secara berpaginasi, seimbang, dan mendukung filter', function (): void {
    $ids = app(LedgerAccountService::class)->ensureDefaults($this->mi->id);
    $cashBoxes = app(CashBoxService::class);
    $miCash = $cashBoxes->defaultFor($this->mi->id, 'cash');
    $miBank = $cashBoxes->defaultFor($this->mi->id, 'bank');
    $ledger = app(CashLedgerService::class);

    // 1. Pemasukan Buku Kas (external_income)
    $grant = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Hibah MI', 'direction' => CashAccount::IN, 'is_active' => true]);
    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $grant->id,
        'amount' => 1_000_000,
        'cash_box_id' => $miCash->id,
        'description' => 'Hibah operasional',
        'source_type' => 'external_income',
    ], $this->admin);

    // 2. Pengeluaran Buku Kas (expense)
    $power = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Listrik MI', 'direction' => CashAccount::OUT, 'is_active' => true]);
    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $power->id,
        'funding_account_id' => $grant->id,
        'amount' => 250_000,
        'cash_box_id' => $miCash->id,
        'description' => 'Bayar listrik',
        'source_type' => 'expense',
    ], $this->admin);

    // 3. Tagihan siswa (payment)
    $student = Student::factory()->create(['unit_id' => $this->mi->id]);
    $spp = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI']);
    $inv = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id, 'amount' => 350_000, 'status' => InvoiceStatus::Unpaid]);
    app(ManualPaymentService::class)->receive($this->admin, $student, PaymentMethod::Cash, [['invoice_id' => $inv->id, 'amount' => 350_000]]);

    // 4. Isi saldo kantin (wallet_topup)
    app(WalletService::class)->topUp($student, 50_000, 'topup-cash:jurnal-1', $this->admin, 'Isi saldo tunai');

    // 5. Mutasi rekening (transfer -> 2 entri)
    $ledger->transfer($miCash, $miBank, 200_000, $this->today, 'Setor ke bank', $this->admin);

    // 6. Jurnal manual
    app(JournalService::class)->create($this->mi->id, $this->today, 'Saldo awal ekuitas', [
        ['ledger_account_id' => $ids['kas'], 'debit' => 500_000, 'credit' => 0],
        ['ledger_account_id' => $ids['equity'], 'debit' => 0, 'credit' => 500_000],
    ], $this->admin);

    $reports = app(LedgerReportService::class);
    // Total: 1 external_income + 1 expense + 1 payment + 1 wallet_topup + 2 transfer + 1 manual = 7 jurnal.
    $all = $reports->journals($this->mi->id, [], 25);
    expect($all['meta']['total'])->toBe(7);

    foreach ($all['data'] as $row) {
        $sumDebit = array_sum(array_column($row['lines'], 'debit'));
        $sumCredit = array_sum(array_column($row['lines'], 'credit'));
        expect($sumDebit)->toBe($sumCredit)->and($sumDebit)->toBeGreaterThan(0);
    }

    $sources = collect($all['data'])->pluck('source')->unique()->all();
    expect($sources)->toContain('manual', 'payment', 'wallet_topup', 'transfer', 'expense', 'external_income');

    // Filter sumber = payment -> tepat 1 baris.
    $onlyPayment = $reports->journals($this->mi->id, ['source' => 'payment'], 25);
    expect($onlyPayment['meta']['total'])->toBe(1)
        ->and($onlyPayment['data'][0]['source'])->toBe('payment');

    // Filter akun = Kas Tunai ($ids['kas']) -> hanya transaksi yang menyentuh Kas Tunai.
    $kasOnly = $reports->journals($this->mi->id, ['account_id' => $ids['kas']], 25);
    expect($kasOnly['meta']['total'])->toBe(6);
    $bankOnly = $reports->journals($this->mi->id, ['account_id' => $miBank->ledger_account_id], 25);
    expect($bankOnly['meta']['total'])->toBe(1)
        ->and($bankOnly['data'][0]['source'])->toBe('transfer');

    // Ekspor mengikuti filter dan seimbang (total debit == total kredit).
    $exportRows = $reports->exportJournals($this->mi->id, ['source' => 'manual']);
    expect($exportRows)->toHaveCount(2);
    $expDebit = array_sum(array_column($exportRows, 5));
    $expCredit = array_sum(array_column($exportRows, 6));
    expect($expDebit)->toBe(500_000)->and($expCredit)->toBe(500_000);

    $this->actingAs($this->admin)
        ->get(route('admin.journals.index', ['unit' => $this->mi->id, 'export' => 'excel', 'source' => 'payment']))
        ->assertOk();
});

it('menegakkan filter unit (IDOR) pada daftar, pembuatan, dan koreksi jurnal', function (): void {
    $miIds = app(LedgerAccountService::class)->ensureDefaults($this->mi->id);
    $miJournal = app(JournalService::class)->create($this->mi->id, $this->today, 'Jurnal MI', [
        ['ledger_account_id' => $miIds['kas'], 'debit' => 100_000, 'credit' => 0],
        ['ledger_account_id' => $miIds['equity'], 'debit' => 0, 'credit' => 100_000],
    ], $this->admin);

    // Bendahara RA tidak boleh melihat jurnal MI via parameter ?unit=.
    $this->actingAs($this->raTreasurer)
        ->get(route('admin.journals.index', ['unit' => $this->mi->id]))
        ->assertForbidden();

    // Bendahara RA boleh melihat unit RA sendiri.
    $this->actingAs($this->raTreasurer)
        ->get(route('admin.journals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/journals')
            ->where('filters.unit', $this->ra->id)
            ->where('unitScoped', true)
        );

    // Bendahara RA tidak boleh membuat jurnal di MI atau mengoreksi jurnal MI.
    $this->actingAs($this->raTreasurer)
        ->post(route('admin.journals.store'), [
            'unit_id' => $this->mi->id,
            'entry_date' => $this->today,
            'description' => 'Lintas unit',
            'lines' => [
                ['ledger_account_id' => $miIds['kas'], 'debit' => 50_000, 'credit' => 0],
                ['ledger_account_id' => $miIds['equity'], 'debit' => 0, 'credit' => 50_000],
            ],
        ])
        ->assertForbidden();

    $this->actingAs($this->raTreasurer)
        ->post(route('admin.journals.reverse', $miJournal), ['reason' => 'Coba lintas unit'])
        ->assertForbidden();

    expect(Journal::query()->whereKey($miJournal->id)->exists())->toBeTrue();
});

it('mengedit jurnal manual: jurnal lama dibalik, jurnal baru dicatat, saldo mengikuti angka baru', function (): void {
    $ids = app(LedgerAccountService::class)->ensureDefaults($this->mi->id);
    $old = app(JournalService::class)->create($this->mi->id, $this->today, 'Saldo awal', [
        ['ledger_account_id' => $ids['kas'], 'debit' => 100_000, 'credit' => 0],
        ['ledger_account_id' => $ids['equity'], 'debit' => 0, 'credit' => 100_000],
    ], $this->admin);

    $payload = [
        'entry_date' => $this->today,
        'description' => 'Saldo awal (benar)',
        'reason' => 'Salah angka',
        'lines' => [
            ['ledger_account_id' => $ids['kas'], 'debit' => 150_000, 'credit' => 0],
            ['ledger_account_id' => $ids['equity'], 'debit' => 0, 'credit' => 150_000],
        ],
    ];

    // Tidak seimbang ditolak dan tidak mengubah apa pun.
    $bad = $payload;
    $bad['lines'][1]['credit'] = 140_000;
    $this->actingAs($this->miTreasurer)->put(route('admin.journals.update', $old), $bad)->assertSessionHasErrors('lines');
    expect(Journal::query()->count())->toBe(1);

    $this->actingAs($this->miTreasurer)->put(route('admin.journals.update', $old), $payload)->assertSessionHasNoErrors();

    expect(Journal::query()->count())->toBe(3)
        ->and(Journal::query()->where('reverses_journal_id', $old->id)->exists())->toBeTrue();
    $new = Journal::query()->where('description', 'Saldo awal (benar)')->firstOrFail();
    expect((int) $new->lines()->sum('debit'))->toBe(150_000);

    // Jurnal yang sudah dikoreksi/diedit tidak bisa diedit lagi.
    $this->actingAs($this->miTreasurer)->put(route('admin.journals.update', $old), $payload)->assertSessionHasErrors('reason');

    // Jurnal baru bisa diedit lagi.
    $this->actingAs($this->miTreasurer)->put(route('admin.journals.update', $new), $payload)->assertSessionHasNoErrors();
    expect(Journal::query()->count())->toBe(5);

    // Lintas unit ditolak.
    $this->actingAs($this->raTreasurer)->put(route('admin.journals.update', $new), $payload)->assertForbidden();
});

it('menandai baris turunan Buku Kas bisa direklasifikasi dan jurnal reklasifikasi seimbang tercatat lewat jurnal manual', function (): void {
    $ids = app(LedgerAccountService::class)->ensureDefaults($this->mi->id);
    $cash = app(CashBoxService::class)->defaultFor($this->mi->id, 'cash');
    $income = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Hibah MI', 'direction' => CashAccount::IN, 'is_active' => true]);
    app(CashLedgerService::class)->record([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $income->id,
        'amount' => 400_000, 'cash_box_id' => $cash->id, 'description' => 'Hibah', 'source_type' => 'external_income',
    ], $this->admin);

    $row = app(LedgerReportService::class)->journals($this->mi->id, ['source' => 'external_income'], 25)['data'][0];
    expect($row['can_reclassify'])->toBeTrue()
        ->and($row['can_reverse'])->toBeFalse()
        ->and($row['edit_lines'])->toHaveCount(2)
        ->and(array_sum(array_column($row['edit_lines'], 'debit')))->toBe(400_000)
        ->and(array_sum(array_column($row['edit_lines'], 'credit')))->toBe(400_000);

    // Pembalikan baris asal + pencatatan ulang ke akun lain, lewat jurnal manual yang sudah ada.
    [$debitLine, $creditLine] = $row['edit_lines'];
    $this->actingAs($this->miTreasurer)->post(route('admin.journals.store'), [
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'description' => 'Reklasifikasi '.$row['number'],
        'lines' => [
            ['ledger_account_id' => $debitLine['ledger_account_id'], 'debit' => 0, 'credit' => 400_000],
            ['ledger_account_id' => $creditLine['ledger_account_id'], 'debit' => 400_000, 'credit' => 0],
            ['ledger_account_id' => $ids['bank'], 'debit' => 400_000, 'credit' => 0],
            ['ledger_account_id' => $creditLine['ledger_account_id'], 'debit' => 0, 'credit' => 400_000],
        ],
    ])->assertSessionHasNoErrors();

    expect(Journal::query()->count())->toBe(1);
});

it('memindahkan jurnal manual ke unit lain: dibalik di unit asal, dicatat ulang dengan akun padanan', function (): void {
    $miIds = app(LedgerAccountService::class)->ensureDefaults($this->mi->id);
    $raIds = app(LedgerAccountService::class)->ensureDefaults($this->ra->id);
    $old = app(JournalService::class)->create($this->mi->id, '2026-12-01', 'Saldo awal TPQ', [
        ['ledger_account_id' => $miIds['kas'], 'debit' => 100_000, 'credit' => 0, 'memo' => 'kas'],
        ['ledger_account_id' => $miIds['equity'], 'debit' => 0, 'credit' => 100_000],
    ], $this->admin);

    // Akun unit terikat tidak boleh memindahkan lintas unit; alasan dan unit tujuan wajib.
    $this->actingAs($this->miTreasurer)->post(route('admin.journals.move-unit', $old), ['unit_id' => $this->ra->id, 'reason' => 'Salah unit'])->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.journals.move-unit', $old), ['unit_id' => $this->ra->id])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post(route('admin.journals.move-unit', $old), ['unit_id' => $this->mi->id, 'reason' => 'Sama'])->assertSessionHasErrors('unit_id');
    expect(Journal::query()->count())->toBe(1);

    $this->actingAs($this->admin)->post(route('admin.journals.move-unit', $old), ['unit_id' => $this->ra->id, 'reason' => 'Salah unit'])
        ->assertSessionHasNoErrors();

    expect(Journal::query()->count())->toBe(3);
    $reversal = Journal::query()->where('reverses_journal_id', $old->id)->firstOrFail();
    expect($reversal->unit_id)->toBe($this->mi->id)
        ->and($reversal->reversal_reason)->toBe('Pindah unit: Salah unit');

    $new = Journal::query()->where('unit_id', $this->ra->id)->firstOrFail();
    expect($new->entry_date->toDateString())->toBe('2026-12-01')
        ->and($new->description)->toBe('Saldo awal TPQ')
        ->and($new->lines()->where('ledger_account_id', $raIds['kas'])->value('debit'))->toBe(100_000)
        ->and($new->lines()->where('ledger_account_id', $raIds['equity'])->value('credit'))->toBe(100_000);

    // Jurnal asal sudah dikoreksi: tidak bisa dipindah lagi.
    $this->actingAs($this->admin)->post(route('admin.journals.move-unit', $old), ['unit_id' => $this->ra->id, 'reason' => 'Ulang'])->assertSessionHasErrors('reason');
    expect(Journal::query()->count())->toBe(3);
});

it('menolak pindah unit bila unit tujuan belum punya akun padanan', function (): void {
    $miIds = app(LedgerAccountService::class)->ensureDefaults($this->mi->id);
    $custom = LedgerAccount::query()->create(['unit_id' => $this->mi->id, 'code' => '9-900', 'name' => 'Akun khusus MI', 'type' => 'expense', 'is_active' => true]);
    $old = app(JournalService::class)->create($this->mi->id, $this->today, 'Beban khusus', [
        ['ledger_account_id' => $custom->id, 'debit' => 5_000, 'credit' => 0],
        ['ledger_account_id' => $miIds['kas'], 'debit' => 0, 'credit' => 5_000],
    ], $this->admin);

    $this->actingAs($this->admin)->post(route('admin.journals.move-unit', $old), ['unit_id' => $this->ra->id, 'reason' => 'Salah unit'])
        ->assertSessionHasErrors('unit_id');

    expect(Journal::query()->count())->toBe(1);
});
