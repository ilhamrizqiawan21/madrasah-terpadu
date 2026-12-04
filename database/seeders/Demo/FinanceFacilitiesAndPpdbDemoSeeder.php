<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\BillingTargetType;
use App\Enums\DiscountKind;
use App\Enums\ExamDelivery;
use App\Enums\ExamPeriodStatus;
use App\Enums\ExamRequirementScope;
use App\Enums\FeeRecurrence;
use App\Enums\InvoiceAdjustmentType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Role as RoleEnum;
use App\Enums\SettingKey;
use App\Enums\StudentStatus;
use App\Enums\TransferProofStatus;
use App\Enums\WalletEntryType;
use App\Models\AcademicYear;
use App\Models\BillingRun;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Models\BosActivity;
use App\Models\BosExpense;
use App\Models\BosTranche;
use App\Models\CanteenProduct;
use App\Models\CanteenTransaction;
use App\Models\CanteenVoucher;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\CooperativeProduct;
use App\Models\CooperativeSale;
use App\Models\ExamEligibilityOverride;
use App\Models\ExamPeriod;
use App\Models\ExamPeriodRequirement;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\HelpdeskTicket;
use App\Models\InventoryAsset;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentNotification;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PayrollSlip;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\ProductCategory;
use App\Models\Setting;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\TransferProof;
use App\Models\TransportRoute;
use App\Models\TransportRouteStudent;
use App\Models\TransportVehicle;
use App\Models\Unit;
use App\Models\User;
use App\Models\VoucherRedemption;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Models\WebsiteMenu;
use App\Models\ZisTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinanceFacilitiesAndPpdbDemoSeeder extends Seeder
{
    public function run(): void
    {
        $mi = Unit::query()->where('code', 'MI')->firstOrFail();
        $ra = Unit::query()->where('code', 'RA')->firstOrFail();
        $tpq = Unit::query()->where('code', 'TPQ')->firstOrFail();
        $activeYear = AcademicYear::query()->where('is_active', true)->firstOrFail();

        $admin = User::query()->where('username', 'admin.uji')->first()
            ?? User::role(RoleEnum::Admin->value)->orderBy('id')->firstOrFail();
        $treasurer = User::query()->where('username', 'bendahara.uji')->first() ?? $admin;
        $cashier = User::query()->where('username', 'kantin.uji')->first() ?? $admin;

        $miStudents = Student::query()
            ->where('unit_id', $mi->id)
            ->where('status', StudentStatus::Active)
            ->orderBy('id')
            ->limit(25)
            ->get();

        if ($miStudents->isEmpty()) {
            return;
        }

        // 1. Keuangan Siswa (FeeTypes, Discounts, BillingRun, Invoices, Payments, TransferProofs, Midtrans, ExamPeriods)
        $this->seedStudentFinance($mi, $ra, $tpq, $miStudents, $treasurer);

        // 2. Akuntansi & Kas (Allocations, CashEntries, BOS, ZIS, Penggajian)
        $this->seedAccountingAndPayroll($mi, $treasurer);

        // 3. Kantin (Wallets, WalletEntries, CanteenTransactions, VoucherRedemptions)
        $this->seedCanteen($mi, $miStudents, $cashier);

        // 4. Fasilitas & Koperasi
        $this->seedCooperativeAndFacilities($mi, $miStudents, $treasurer, $admin);

        // 5. Pengaduan (Helpdesk)
        $this->seedHelpdesk($mi, $admin);

        // 6. PPDB
        $this->seedPpdb($mi, $ra, $activeYear, $admin, $treasurer);

        // 7. Website Menu & Pengaturan Identitas/SEO
        $this->seedWebsiteMenusAndSettings();
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedStudentFinance(Unit $mi, Unit $ra, Unit $tpq, Collection $students, User $treasurer): void
    {
        $sppMi = FeeType::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'SPP Bulanan MI'],
            ['category' => 'spp', 'recurrence' => FeeRecurrence::Monthly, 'default_amount' => 250_000, 'is_active' => true],
        );
        $gedungMi = FeeType::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Uang Gedung & Sarpras'],
            ['category' => 'gedung', 'recurrence' => FeeRecurrence::Once, 'default_amount' => 1_500_000, 'is_active' => true],
        );
        $ujianMi = FeeType::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Biaya Ujian Semester'],
            ['category' => 'ujian', 'recurrence' => FeeRecurrence::Once, 'default_amount' => 150_000, 'is_active' => true],
        );
        FeeType::query()->firstOrCreate(
            ['unit_id' => $ra->id, 'name' => 'SPP Bulanan RA'],
            ['category' => 'spp', 'recurrence' => FeeRecurrence::Monthly, 'default_amount' => 200_000, 'is_active' => true],
        );
        FeeType::query()->firstOrCreate(
            ['unit_id' => $tpq->id, 'name' => 'Infaq Bulanan TPQ'],
            ['category' => 'spp', 'recurrence' => FeeRecurrence::Monthly, 'default_amount' => 75_000, 'is_active' => true],
        );

        // Diskon & Beasiswa
        $today = CarbonImmutable::now('Asia/Makassar');
        StudentDiscount::query()->firstOrCreate(
            ['student_id' => $students[0]->id, 'fee_type_id' => $sppMi->id],
            [
                'kind' => DiscountKind::Percent,
                'value' => 50,
                'valid_from' => '2026-07-01',
                'valid_until' => '2027-06-30',
                'reason' => 'Beasiswa Prestasi Tahfidz 50%',
                'is_active' => true,
                'created_by' => $treasurer->id,
            ],
        );
        if ($students->count() > 1) {
            StudentDiscount::query()->firstOrCreate(
                ['student_id' => $students[1]->id, 'fee_type_id' => $sppMi->id],
                [
                    'kind' => DiscountKind::Fixed,
                    'value' => 100_000,
                    'valid_from' => '2026-07-01',
                    'valid_until' => '2027-06-30',
                    'reason' => 'Keringanan Saudara Kandung',
                    'is_active' => true,
                    'created_by' => $treasurer->id,
                ],
            );
        }

        // BillingRun + Tagihan (Invoices) Juli - November 2026
        if (BillingRun::query()->where('fee_type_id', $sppMi->id)->doesntExist()) {
            $run = BillingRun::query()->create([
                'fee_type_id' => $sppMi->id,
                'target_type' => BillingTargetType::Unit,
                'target_payload' => ['unit_id' => $mi->id],
                'period_from' => '2026-07-01',
                'period_to' => '2026-11-01',
                'due_day' => 10,
                'amount' => 250_000,
                'created_by' => $treasurer->id,
                'invoice_count' => 0,
                'total_amount' => 0,
            ]);

            $months = [
                ['2026-07-01', '2026-07-10', 'SPP Juli 2026'],
                ['2026-08-01', '2026-08-10', 'SPP Agustus 2026'],
                ['2026-09-01', '2026-09-10', 'SPP September 2026'],
                ['2026-10-01', '2026-10-10', 'SPP Oktober 2026'],
                ['2026-11-01', '2026-11-10', 'SPP November 2026'],
            ];

            $invCount = 0;
            $invTotal = 0;
            $receiptSeq = 100;

            foreach ($students->take(15) as $sIdx => $student) {
                foreach ($months as $mIdx => [$period, $due, $desc]) {
                    $amount = 250_000;
                    $adj = $sIdx === 0 ? 125_000 : 0;
                    $net = $amount - $adj;

                    // Mix of paid, partial, unpaid
                    $paid = 0;
                    $status = InvoiceStatus::Unpaid;
                    if ($mIdx <= 2 || ($mIdx === 3 && $sIdx < 10)) {
                        $paid = $net;
                        $status = InvoiceStatus::Paid;
                    } elseif ($mIdx === 3 && $sIdx < 13) {
                        $paid = 100_000;
                        $status = InvoiceStatus::Partial;
                    } elseif ($mIdx === 4 && $sIdx < 5) {
                        $paid = $net;
                        $status = InvoiceStatus::Paid;
                    }

                    $invoice = Invoice::query()->create([
                        'student_id' => $student->id,
                        'fee_type_id' => $sppMi->id,
                        'billing_run_id' => $run->id,
                        'period' => $period,
                        'description' => $desc,
                        'amount' => $amount,
                        'adjustment_total' => $adj,
                        'paid_total' => $paid,
                        'due_date' => $due,
                        'status' => $status,
                    ]);

                    if ($adj > 0) {
                        InvoiceAdjustment::query()->create([
                            'invoice_id' => $invoice->id,
                            'type' => InvoiceAdjustmentType::Discount,
                            'amount' => $adj,
                            'reason' => 'Beasiswa Prestasi Tahfidz 50%',
                            'created_by' => $treasurer->id,
                            'created_at' => $period,
                        ]);
                    }

                    if ($paid > 0) {
                        $receiptSeq++;
                        $payment = Payment::query()->create([
                            'student_id' => $student->id,
                            'method' => $mIdx % 2 === 0 ? PaymentMethod::Cash : PaymentMethod::Transfer,
                            'amount' => $paid,
                            'paid_at' => CarbonImmutable::parse($due)->subDays(2),
                            'received_by' => $treasurer->id,
                            'reference' => $mIdx % 2 === 0 ? null : 'TRF-BSI-'.$receiptSeq,
                            'receipt_number' => 'KWT/2026/'.str_pad((string) $receiptSeq, 5, '0', STR_PAD_LEFT),
                            'created_at' => CarbonImmutable::parse($due)->subDays(2),
                        ]);

                        PaymentAllocation::query()->create([
                            'payment_id' => $payment->id,
                            'invoice_id' => $invoice->id,
                            'amount' => $paid,
                        ]);
                    }

                    $invCount++;
                    $invTotal += $amount;
                }

                // Uang gedung & ujian untuk sebagian siswa
                if ($sIdx < 5) {
                    Invoice::query()->firstOrCreate(
                        ['student_id' => $student->id, 'fee_type_id' => $gedungMi->id, 'description' => 'Uang Gedung TA 2026/2027'],
                        [
                            'amount' => 1_500_000,
                            'adjustment_total' => 0,
                            'paid_total' => $sIdx < 2 ? 1_500_000 : 750_000,
                            'due_date' => '2026-08-30',
                            'status' => $sIdx < 2 ? InvoiceStatus::Paid : InvoiceStatus::Partial,
                        ],
                    );
                }

                Invoice::query()->firstOrCreate(
                    ['student_id' => $student->id, 'fee_type_id' => $ujianMi->id, 'description' => 'Biaya PAS Ganjil 2026'],
                    [
                        'amount' => 150_000,
                        'adjustment_total' => 0,
                        'paid_total' => $sIdx < 8 ? 150_000 : 0,
                        'due_date' => '2026-12-01',
                        'status' => $sIdx < 8 ? InvoiceStatus::Paid : InvoiceStatus::Unpaid,
                    ],
                );
            }

            $run->update(['invoice_count' => $invCount, 'total_amount' => $invTotal]);
            DB::table('receipt_sequences')->updateOrInsert(['year' => 2026], ['last_number' => $receiptSeq]);
        }

        // Bukti Transfer dari Wali
        $guardian = Guardian::query()->orderBy('id')->first();
        $unpaidInvoice = Invoice::query()->where('status', InvoiceStatus::Unpaid)->first();
        if ($guardian !== null && $unpaidInvoice !== null) {
            TransferProof::query()->firstOrCreate(
                ['invoice_id' => $unpaidInvoice->id, 'guardian_id' => $guardian->id],
                [
                    'student_id' => $unpaidInvoice->student_id,
                    'amount' => $unpaidInvoice->amount - $unpaidInvoice->adjustment_total - $unpaidInvoice->paid_total,
                    'proof_path' => 'transfer-proofs/sample-bukti.jpg',
                    'notes' => 'Transfer via BSI Mobile a.n. '.$guardian->name,
                    'status' => TransferProofStatus::Pending,
                ],
            );
        }

        // Midtrans PaymentOrder sample
        if ($guardian !== null && PaymentOrder::query()->count() < 3) {
            $orderId = 'MT-DEMO-'.date('Ymd').'-01';
            if (PaymentOrder::query()->where('order_id', $orderId)->doesntExist()) {
                $po = PaymentOrder::query()->create([
                    'order_id' => $orderId,
                    'guardian_id' => $guardian->id,
                    'purpose' => PaymentOrderPurpose::WalletTopup,
                    'student_id' => $students[0]->id,
                    'gross_amount' => 100_000,
                    'status' => PaymentOrderStatus::Paid,
                    'snap_token' => 'demo-snap-token-100k',
                    'payment_type' => 'qris',
                    'paid_at' => $today->subDays(2),
                    'expires_at' => $today->subDays(1),
                ]);

                PaymentOrderItem::query()->create([
                    'payment_order_id' => $po->id,
                    'invoice_id' => null,
                    'description' => 'Isi Saldo Kantin Rp 100.000',
                    'amount' => 100_000,
                ]);

                PaymentNotification::query()->create([
                    'order_id' => $orderId,
                    'transaction_status' => 'settlement',
                    'status_code' => '200',
                    'signature_valid' => true,
                    'payload' => ['order_id' => $orderId, 'transaction_status' => 'settlement', 'gross_amount' => '100000.00'],
                    'processed_at' => $today->subDays(2),
                    'process_result' => 'paid',
                    'received_at' => $today->subDays(2),
                ]);
            }
        }

        // Periode Syarat Ujian
        $examPeriod = ExamPeriod::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'PAS Ganjil 2026/2027'],
            [
                'delivery' => ExamDelivery::Cbt,
                'starts_on' => '2026-12-07',
                'ends_on' => '2026-12-14',
                'status' => ExamPeriodStatus::Active,
                'created_by' => $treasurer->id,
            ],
        );

        ExamPeriodRequirement::query()->firstOrCreate(
            ['exam_period_id' => $examPeriod->id, 'fee_type_id' => $sppMi->id],
            ['period_until' => '2026-11-01', 'invoice_scope' => ExamRequirementScope::UpToPeriod],
        );

        if ($students->count() > 12) {
            ExamEligibilityOverride::query()->firstOrCreate(
                ['exam_period_id' => $examPeriod->id, 'student_id' => $students[12]->id],
                [
                    'reason' => 'Orang tua sudah membuat surat pernyataan pelunasan minggu depan.',
                    'granted_by' => $treasurer->id,
                    'granted_at' => $today->subDay(),
                ],
            );
        }
    }

    private function seedAccountingAndPayroll(Unit $mi, User $treasurer): void
    {
        $sppAccount = CashAccount::query()->where('unit_id', $mi->id)->where('code', '4.1')->first()
            ?? CashAccount::query()->where('unit_id', $mi->id)->where('direction', 'in')->firstOrFail();
        $hibahAccount = CashAccount::query()->where('unit_id', $mi->id)->where('code', '4.3')->first() ?? $sppAccount;
        $opsExpense = CashAccount::query()->where('unit_id', $mi->id)->where('code', '5.1')->first()
            ?? CashAccount::query()->where('unit_id', $mi->id)->where('direction', 'out')->firstOrFail();
        $salaryExpense = CashAccount::query()->where('unit_id', $mi->id)->where('code', '5.3')->first() ?? $opsExpense;

        // Alokasi dana
        DB::table('cash_account_allocations')->updateOrInsert([
            'expense_account_id' => $opsExpense->id,
            'income_account_id' => $sppAccount->id,
        ], ['created_at' => now(), 'updated_at' => now()]);
        DB::table('cash_account_allocations')->updateOrInsert([
            'expense_account_id' => $salaryExpense->id,
            'income_account_id' => $sppAccount->id,
        ], ['created_at' => now(), 'updated_at' => now()]);

        // Pastikan saldo SPP cukup untuk pengeluaran & gaji
        $today = CarbonImmutable::now('Asia/Makassar');
        if (CashEntry::query()->where('unit_id', $mi->id)->where('description', 'Penerimaan SPP Kolektif November 2026')->doesntExist()) {
            CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-05',
                'cash_account_id' => $sppAccount->id,
                'direction' => 'in',
                'amount' => 35_000_000,
                'cash_box' => 'bank',
                'funding_account_id' => $sppAccount->id,
                'reference_no' => 'BKM/2026/11/001',
                'counterparty' => 'Wali Murid MI',
                'description' => 'Penerimaan SPP Kolektif November 2026',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(20),
            ]);

            CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-10',
                'cash_account_id' => $hibahAccount->id,
                'direction' => 'in',
                'amount' => 10_000_000,
                'cash_box' => 'cash',
                'funding_account_id' => $hibahAccount->id,
                'reference_no' => 'BKM/2026/11/002',
                'counterparty' => 'Donatur Yayasan',
                'description' => 'Donasi Pengembangan Perpustakaan',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(15),
            ]);

            CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-14',
                'cash_account_id' => $opsExpense->id,
                'direction' => 'out',
                'amount' => 1_850_000,
                'cash_box' => 'cash',
                'funding_account_id' => $sppAccount->id,
                'reference_no' => 'BKK/2026/11/001',
                'counterparty' => 'Toko ATK Sejahtera',
                'description' => 'Pengadaan ATK dan Kertas HVS Ujian Semester',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(10),
            ]);
        }

        // Dana BOS Masuk + RKAS BOS + BKU BOS
        $bosIncome = CashAccount::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'system_key' => 'bos_income'],
            ['name' => 'Dana BOS', 'direction' => 'in', 'is_active' => true],
        );
        $bosExpenseAcc = CashAccount::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'system_key' => 'bos_expense'],
            ['name' => 'Belanja BOS', 'direction' => 'out', 'is_active' => true],
        );

        if (BosTranche::query()->where('unit_id', $mi->id)->doesntExist()) {
            $bosInEntry = CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-09-15',
                'cash_account_id' => $bosIncome->id,
                'direction' => 'in',
                'amount' => 45_000_000,
                'cash_box' => 'bank',
                'funding_account_id' => $bosIncome->id,
                'reference_no' => 'SP2D-BOS-2026-T2',
                'counterparty' => 'Kemenag RI',
                'description' => 'Pencairan Dana BOS Reguler Tahap 2 Tahun 2026',
                'source_type' => 'bos_tranche',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subMonths(2),
            ]);

            $tranche = BosTranche::query()->create([
                'unit_id' => $mi->id,
                'fiscal_year' => 2026,
                'fund_type' => 'reguler',
                'name' => 'BOS Reguler Tahap 2 2026',
                'received_date' => '2026-09-15',
                'amount' => 45_000_000,
                'cash_box' => 'bank',
                'reference_no' => 'SP2D-BOS-2026-T2',
                'notes' => 'Dana BOS Tahap 2 MI',
                'cash_entry_id' => $bosInEntry->id,
                'recorded_by' => $treasurer->id,
            ]);

            $act1 = BosActivity::query()->create([
                'bos_tranche_id' => $tranche->id,
                'code' => '03.02.01',
                'name' => 'Pengembangan Perpustakaan & Buku Paket',
                'budget' => 15_000_000,
            ]);
            $act2 = BosActivity::query()->create([
                'bos_tranche_id' => $tranche->id,
                'code' => '05.05.02',
                'name' => 'Pelaksanaan Asesmen & Ujian Madrasah',
                'budget' => 12_000_000,
            ]);

            $expEntry1 = CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-10-12',
                'cash_account_id' => $bosExpenseAcc->id,
                'direction' => 'out',
                'amount' => 6_500_000,
                'cash_box' => 'bank',
                'funding_account_id' => $bosIncome->id,
                'reference_no' => 'KW-BOS-01',
                'counterparty' => 'Penerbit Erlangga',
                'description' => 'Pembelian buku paket kurikulum merdeka kelas 1-4',
                'source_type' => 'bos_expense',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(30),
            ]);

            BosExpense::query()->create([
                'bos_activity_id' => $act1->id,
                'spent_date' => '2026-10-12',
                'amount' => 6_500_000,
                'cash_box' => 'bank',
                'reference_no' => 'KW-BOS-01',
                'vendor' => 'Penerbit Erlangga',
                'description' => 'Pembelian buku paket kurikulum merdeka kelas 1-4',
                'cash_entry_id' => $expEntry1->id,
                'recorded_by' => $treasurer->id,
            ]);

            $expEntry2 = CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-18',
                'cash_account_id' => $bosExpenseAcc->id,
                'direction' => 'out',
                'amount' => 3_250_000,
                'cash_box' => 'cash',
                'funding_account_id' => $bosIncome->id,
                'reference_no' => 'KW-BOS-02',
                'counterparty' => 'Percetakan Kolaka Jaya',
                'description' => 'Penggandaan naskah soal dan lembar jawab ujian',
                'source_type' => 'bos_expense',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(8),
            ]);

            BosExpense::query()->create([
                'bos_activity_id' => $act2->id,
                'spent_date' => '2026-11-18',
                'amount' => 3_250_000,
                'cash_box' => 'cash',
                'reference_no' => 'KW-BOS-02',
                'vendor' => 'Percetakan Kolaka Jaya',
                'description' => 'Penggandaan naskah soal dan lembar jawab ujian',
                'cash_entry_id' => $expEntry2->id,
                'recorded_by' => $treasurer->id,
            ]);
        }

        // ZIS (Zakat, Infak, Shodaqoh)
        $zisInfaq = CashAccount::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'system_key' => 'zis_infaq'],
            ['name' => 'ZIS · Infaq', 'direction' => 'in', 'is_active' => true],
        );
        $zisZakat = CashAccount::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'system_key' => 'zis_zakat_mal'],
            ['name' => 'ZIS · Zakat Mal', 'direction' => 'in', 'is_active' => true],
        );
        $zisOutAcc = CashAccount::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'system_key' => 'zis_distribution'],
            ['name' => 'Penyaluran ZIS', 'direction' => 'out', 'is_active' => true],
        );

        if (ZisTransaction::query()->where('unit_id', $mi->id)->doesntExist()) {
            $zisIn1 = CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-06',
                'cash_account_id' => $zisInfaq->id,
                'direction' => 'in',
                'amount' => 2_500_000,
                'cash_box' => 'cash',
                'funding_account_id' => $zisInfaq->id,
                'counterparty' => 'Wali Murid MI (Infaq Jumat)',
                'description' => 'Infaq Jumat Pekan 1 November 2026',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(20),
            ]);
            ZisTransaction::query()->create([
                'unit_id' => $mi->id,
                'kind' => 'receive',
                'category' => 'infaq',
                'transaction_date' => '2026-11-06',
                'amount' => 2_500_000,
                'cash_box' => 'cash',
                'party_type' => 'guardian',
                'party_name' => 'Wali Murid MI (Infaq Jumat)',
                'reference_no' => 'ZIS-IN-001',
                'notes' => 'Infaq Jumat kolektif',
                'cash_entry_id' => $zisIn1->id,
                'recorded_by' => $treasurer->id,
            ]);

            $zisIn2 = CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-12',
                'cash_account_id' => $zisZakat->id,
                'direction' => 'in',
                'amount' => 5_000_000,
                'cash_box' => 'bank',
                'funding_account_id' => $zisZakat->id,
                'counterparty' => 'H. Abdul Malik',
                'description' => 'Zakat Mal H. Abdul Malik',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(14),
            ]);
            ZisTransaction::query()->create([
                'unit_id' => $mi->id,
                'kind' => 'receive',
                'category' => 'zakat_mal',
                'transaction_date' => '2026-11-12',
                'amount' => 5_000_000,
                'cash_box' => 'bank',
                'party_type' => 'public',
                'party_name' => 'H. Abdul Malik',
                'reference_no' => 'ZIS-IN-002',
                'notes' => 'Zakat Mal tahunan',
                'cash_entry_id' => $zisIn2->id,
                'recorded_by' => $treasurer->id,
            ]);

            $zisOut1 = CashEntry::query()->create([
                'unit_id' => $mi->id,
                'entry_date' => '2026-11-20',
                'cash_account_id' => $zisOutAcc->id,
                'direction' => 'out',
                'amount' => 1_500_000,
                'cash_box' => 'cash',
                'funding_account_id' => $zisInfaq->id,
                'counterparty' => 'Santunan Siswa Yatim & Dhuafa',
                'description' => 'Penyaluran santunan bulanan siswa yatim/dhuafa',
                'recorded_by' => $treasurer->id,
                'created_at' => $today->subDays(7),
            ]);
            ZisTransaction::query()->create([
                'unit_id' => $mi->id,
                'kind' => 'distribute',
                'category' => 'infaq',
                'transaction_date' => '2026-11-20',
                'amount' => 1_500_000,
                'cash_box' => 'cash',
                'party_type' => 'student_aid',
                'party_name' => '5 Siswa Yatim & Dhuafa MI',
                'reference_no' => 'ZIS-OUT-001',
                'notes' => 'Bantuan biaya sekolah & perlengkapan',
                'cash_entry_id' => $zisOut1->id,
                'recorded_by' => $treasurer->id,
            ]);
        }

        // Penggajian (PayrollSlips) untuk Oktober (paid) & November (draft)
        $payrollAcc = CashAccount::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'system_key' => 'payroll'],
            ['name' => 'Penggajian Pegawai', 'direction' => 'out', 'is_active' => true],
        );
        $profiles = StaffProfile::query()->with('user')->get();
        foreach ($profiles as $profile) {
            $teachingHours = $profile->hourly_rate > 0 ? 24 : 0;

            // Oktober 2026 (Paid)
            if (PayrollSlip::query()->where('staff_profile_id', $profile->id)->where('period', '2026-10-01')->doesntExist()) {
                $net = $profile->base_salary + $profile->allowance + ($teachingHours * $profile->hourly_rate);
                $payEntry = CashEntry::query()->create([
                    'unit_id' => $profile->unit_id ?? $mi->id,
                    'entry_date' => '2026-10-28',
                    'cash_account_id' => $payrollAcc->id,
                    'direction' => 'out',
                    'amount' => $net,
                    'cash_box' => 'bank',
                    'funding_account_id' => $sppAccount->id,
                    'counterparty' => $profile->user->name,
                    'description' => 'Gaji Oktober 2026 · '.$profile->user->name,
                    'recorded_by' => $treasurer->id,
                    'created_at' => $today->subMonths(1),
                ]);

                PayrollSlip::query()->create([
                    'unit_id' => $profile->unit_id ?? $mi->id,
                    'staff_profile_id' => $profile->id,
                    'period' => '2026-10-01',
                    'base_salary' => $profile->base_salary,
                    'allowance' => $profile->allowance,
                    'teaching_hours' => $teachingHours,
                    'hourly_rate' => $profile->hourly_rate,
                    'bonus' => 0,
                    'attendance_deduction' => 0,
                    'loan_deduction' => 0,
                    'other_deduction' => 0,
                    'status' => 'paid',
                    'paid_date' => '2026-10-28',
                    'cash_box' => 'bank',
                    'cash_entry_id' => $payEntry->id,
                    'recorded_by' => $treasurer->id,
                ]);
            }

            // November 2026 (Draft)
            PayrollSlip::query()->firstOrCreate(
                ['staff_profile_id' => $profile->id, 'period' => '2026-11-01'],
                [
                    'unit_id' => $profile->unit_id ?? $mi->id,
                    'base_salary' => $profile->base_salary,
                    'allowance' => $profile->allowance,
                    'teaching_hours' => $teachingHours,
                    'hourly_rate' => $profile->hourly_rate,
                    'bonus' => 100_000,
                    'attendance_deduction' => 15_000,
                    'loan_deduction' => 0,
                    'other_deduction' => 0,
                    'notes' => 'Draf gaji bulan November 2026',
                    'status' => 'draft',
                    'recorded_by' => $treasurer->id,
                ],
            );
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedCanteen(Unit $mi, Collection $students, User $cashier): void
    {
        $products = CanteenProduct::query()->where('unit_id', $mi->id)->where('is_active', true)->get();
        $today = CarbonImmutable::now('Asia/Makassar');

        foreach ($students->take(15) as $idx => $student) {
            $wallet = Wallet::query()->firstOrCreate(
                ['student_id' => $student->id],
                ['balance' => 0, 'daily_limit' => 25_000, 'is_frozen' => false],
            );

            $topupKey = "demo-topup-{$student->id}";
            if (WalletEntry::query()->where('idempotency_key', $topupKey)->doesntExist()) {
                $topupAmount = 100_000 + ($idx * 10_000);
                $newBal = $wallet->balance + $topupAmount;
                WalletEntry::query()->create([
                    'wallet_id' => $wallet->id,
                    'type' => WalletEntryType::Topup,
                    'amount' => $topupAmount,
                    'balance_after' => $newBal,
                    'idempotency_key' => $topupKey,
                    'description' => 'Setor tunai saldo kantin',
                    'created_by' => $cashier->id,
                    'created_at' => $today->subDays(10),
                ]);
                $wallet->update(['balance' => $newBal]);
            }

            if ($idx < 6 && $products->isNotEmpty()) {
                $txKey = "demo-canteen-tx-{$student->id}";
                if (WalletEntry::query()->where('idempotency_key', $txKey)->doesntExist()) {
                    $prod = $products[$idx % $products->count()];
                    $qty = 2;
                    $total = $prod->price * $qty;

                    $voucher = CanteenVoucher::query()
                        ->where('student_id', $student->id)
                        ->where('remaining', '>', 0)
                        ->first();

                    $fromVoucher = 0;
                    if ($voucher !== null) {
                        $fromVoucher = min($voucher->remaining, $total);
                        $voucher->decrement('remaining', $fromVoucher);
                    }
                    $fromWallet = $total - $fromVoucher;

                    $tx = CanteenTransaction::query()->create([
                        'student_id' => $student->id,
                        'cashier_id' => $cashier->id,
                        'client_uuid' => (string) Str::uuid(),
                        'total' => $total,
                        'paid_from_vouchers' => $fromVoucher,
                        'paid_from_wallet' => $fromWallet,
                        'items' => [['product_id' => $prod->id, 'name' => $prod->name, 'qty' => $qty, 'price' => $prod->price]],
                        'created_at' => $today->subDays($idx % 4),
                    ]);

                    if ($fromVoucher > 0) {
                        VoucherRedemption::query()->create([
                            'canteen_voucher_id' => $voucher->id,
                            'canteen_transaction_id' => $tx->id,
                            'amount' => $fromVoucher,
                            'created_at' => $today->subDays($idx % 4),
                        ]);
                    }

                    if ($fromWallet > 0 && $wallet->balance >= $fromWallet) {
                        $newBal = $wallet->balance - $fromWallet;
                        WalletEntry::query()->create([
                            'wallet_id' => $wallet->id,
                            'type' => WalletEntryType::Purchase,
                            'amount' => -$fromWallet,
                            'balance_after' => $newBal,
                            'idempotency_key' => $txKey,
                            'reference_type' => CanteenTransaction::class,
                            'reference_id' => $tx->id,
                            'description' => 'Belanja kantin: '.$prod->name,
                            'created_by' => $cashier->id,
                            'created_at' => $today->subDays($idx % 4),
                        ]);
                        $wallet->update(['balance' => $newBal]);
                    }
                }
            }
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedCooperativeAndFacilities(Unit $mi, Collection $students, User $treasurer, User $admin): void
    {
        // Kategori & Produk Koperasi
        $catSeragam = ProductCategory::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'module' => 'cooperative', 'name' => 'Seragam Sekolah'],
        );
        $catAtk = ProductCategory::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'module' => 'cooperative', 'name' => 'Buku & Atribut'],
        );

        $coopProducts = [
            [$catSeragam->id, 'Seragam Putih Merah', 'M', 110_000, 35],
            [$catSeragam->id, 'Seragam Putih Merah', 'L', 120_000, 28],
            [$catSeragam->id, 'Seragam Pramuka Lengkap', 'M', 135_000, 20],
            [$catSeragam->id, 'Baju Olahraga Madrasah', 'M', 95_000, 40],
            [$catAtk->id, 'Paket Buku Tulis Yayasan (10 pcs)', 'Standar', 45_000, 60],
            [$catAtk->id, 'Jilbab Putih Bordir MI', 'All Size', 35_000, 50],
        ];

        $seededCoop = [];
        foreach ($coopProducts as [$catId, $name, $size, $price, $stock]) {
            $seededCoop[] = CooperativeProduct::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'name' => $name, 'size' => $size],
                [
                    'product_category_id' => $catId,
                    'price' => $price,
                    'stock' => $stock,
                    'is_active' => true,
                ],
            );
        }

        // Penjualan Koperasi (jadi tagihan)
        $coopFee = FeeType::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Koperasi & Seragam'],
            ['category' => 'koperasi', 'recurrence' => FeeRecurrence::Once, 'default_amount' => 0, 'is_active' => true],
        );

        if (CooperativeSale::query()->where('unit_id', $mi->id)->doesntExist()) {
            $today = CarbonImmutable::now('Asia/Makassar');
            foreach ($students->take(4) as $idx => $student) {
                $prod = $seededCoop[$idx % count($seededCoop)];
                $inv = Invoice::query()->create([
                    'student_id' => $student->id,
                    'fee_type_id' => $coopFee->id,
                    'description' => 'Koperasi: '.$prod->name.' ('.$prod->size.')',
                    'amount' => $prod->price,
                    'adjustment_total' => 0,
                    'paid_total' => $idx < 2 ? $prod->price : 0,
                    'due_date' => $today->addDays(30)->toDateString(),
                    'status' => $idx < 2 ? InvoiceStatus::Paid : InvoiceStatus::Unpaid,
                ]);

                CooperativeSale::query()->create([
                    'unit_id' => $mi->id,
                    'student_id' => $student->id,
                    'cooperative_product_id' => $prod->id,
                    'product_name' => $prod->name,
                    'product_size' => $prod->size,
                    'unit_price' => $prod->price,
                    'qty' => 1,
                    'total' => $prod->price,
                    'payment_method' => 'invoice',
                    'invoice_id' => $inv->id,
                    'sold_by' => $treasurer->id,
                    'sold_at' => $today->subDays($idx + 1),
                ]);
            }
        }

        // Inventaris
        $assets = [
            ['INV-MI-001', 'Proyektor LCD Epson EB-X500', 'Elektronik', 'Ruang Kelas 1-A', 6, 'good'],
            ['INV-MI-002', 'Meja & Kursi Siswa Kayu Jati', 'Mebelair', 'Gedung Utama MI', 120, 'good'],
            ['INV-MI-003', 'Papan Tulis Whiteboard 240x120', 'Perlengkapan Kelas', 'Semua Ruang Kelas', 12, 'good'],
            ['INV-MI-004', 'Unit AC Split 1.5 PK Daikin', 'Elektronik', 'Ruang Guru & Lab Komputer', 8, 'good'],
            ['INV-MI-005', 'Komputer Desktop Lab CBT', 'Elektronik', 'Lab Komputer MI', 20, 'fair'],
        ];

        foreach ($assets as [$code, $name, $cat, $loc, $qty, $cond]) {
            InventoryAsset::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'code' => $code],
                [
                    'name' => $name,
                    'category' => $cat,
                    'location' => $loc,
                    'quantity' => $qty,
                    'condition' => $cond,
                    'acquired_on' => '2025-07-15',
                ],
            );
        }

        // Perpustakaan: Kategori, Buku, Peminjaman
        $catFikih = BookCategory::query()->firstOrCreate(['name' => 'Fikih & Ibadah'], ['description' => 'Buku tuntunan ibadah dan fikih dasar']);
        $catSiroh = BookCategory::query()->firstOrCreate(['name' => 'Siroh & Kisah Teladan'], ['description' => 'Kisah nabi, sahabat, dan teladan Islam']);
        $catSains = BookCategory::query()->firstOrCreate(['name' => 'Sains & Pengetahuan Umum'], ['description' => 'Buku pelajaran dan ensiklopedia sains']);

        $booksData = [
            [$catFikih->id, 'BK-001', 'Tuntunan Sholat Lengkap Bergambar', 'Ust. Mahmud Yunus', 'Pustaka Hikmah', 2024, '978-602-1111-01-1', 15],
            [$catSiroh->id, 'BK-002', 'Kisah Teladan 25 Nabi dan Rasul', 'Dr. Ahmad Al-Bani', 'Darul Ilmi', 2023, '978-602-1111-02-8', 12],
            [$catSains->id, 'BK-003', 'Ensiklopedia Sains Islam untuk Anak', 'Tim Sains Nusantara', 'Erlangga', 2025, '978-602-1111-03-5', 10],
            [$catSiroh->id, 'BK-004', 'Biografi Khulafaur Rasyidin', 'Prof. Ali Ash-Shallabi', 'Pustaka Al-Kautsar', 2024, '978-602-1111-04-2', 8],
        ];

        $books = [];
        foreach ($booksData as [$catId, $code, $title, $author, $pub, $year, $isbn, $stock]) {
            $books[] = Book::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'code' => $code],
                [
                    'book_category_id' => $catId,
                    'title' => $title,
                    'author' => $author,
                    'publisher' => $pub,
                    'publish_year' => $year,
                    'isbn' => $isbn,
                    'stock' => $stock,
                    'available_stock' => $stock,
                ],
            );
        }

        if (BookLoan::query()->where('unit_id', $mi->id)->doesntExist()) {
            $today = CarbonImmutable::now('Asia/Makassar');
            foreach ($students->take(4) as $idx => $student) {
                $book = $books[$idx % count($books)];
                $returned = $idx < 2;
                BookLoan::query()->create([
                    'unit_id' => $mi->id,
                    'book_id' => $book->id,
                    'student_id' => $student->id,
                    'borrowed_on' => $today->subDays(10 - $idx)->toDateString(),
                    'due_on' => $today->subDays(3 - $idx)->toDateString(),
                    'returned_on' => $returned ? $today->subDays(2)->toDateString() : null,
                    'status' => $returned ? 'returned' : 'borrowed',
                    'fine_amount' => 0,
                    'recorded_by' => $admin->id,
                ]);
                if (! $returned && $book->available_stock > 0) {
                    $book->decrement('available_stock');
                }
            }
        }

        // Antar-Jemput: Kendaraan & Rute
        $v1 = TransportVehicle::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'code' => 'AJ-01'],
            [
                'plate_number' => 'DT 1234 AB',
                'name' => 'Minibus Elf Yayasan 01',
                'driver_name' => 'Pak Hendra',
                'driver_phone' => '081341009911',
                'capacity' => 14,
                'is_active' => true,
            ],
        );
        $v2 = TransportVehicle::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'code' => 'AJ-02'],
            [
                'plate_number' => 'DT 5678 CD',
                'name' => 'Minibus Hiace Yayasan 02',
                'driver_name' => 'Pak Suryadi',
                'driver_phone' => '081341009922',
                'capacity' => 12,
                'is_active' => true,
            ],
        );

        $r1 = TransportRoute::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Rute 1 · Pomalaa - Lalombaa'],
            [
                'vehicle_id' => $v1->id,
                'pickup_area' => 'Pomalaa, Tahoa, Lalombaa',
                'departure_time' => '06:00',
                'return_time' => '14:00',
                'monthly_fee' => 150_000,
                'is_active' => true,
            ],
        );
        $r2 = TransportRoute::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Rute 2 · Wundulako - Balandete'],
            [
                'vehicle_id' => $v2->id,
                'pickup_area' => 'Wundulako, Sabilambo, Balandete',
                'departure_time' => '06:10',
                'return_time' => '14:00',
                'monthly_fee' => 125_000,
                'is_active' => true,
            ],
        );

        foreach ($students->take(6) as $idx => $student) {
            TransportRouteStudent::query()->firstOrCreate(
                ['route_id' => $idx < 3 ? $r1->id : $r2->id, 'student_id' => $student->id],
                ['pickup_point' => $idx < 3 ? 'Simpang Empat Lalombaa' : 'Masjid Agung Kolaka'],
            );
        }
    }

    private function seedHelpdesk(Unit $mi, User $admin): void
    {
        $tickets = [
            ['HD-2026-001', 'Fasilitas', 'high', 'AC Ruang Kelas 2-A kurang dingin', 'Mohon pengecekan unit AC di ruang kelas 2-A karena terasa kurang sejuk sejak kemarin.', 'in_progress', 'Teknisi dijadwalkan melakukan cuci AC hari ini pukul 14:30 WITA.'],
            ['HD-2026-002', 'Akademik', 'normal', 'Permintaan cetak ulang kartu RFID siswa', 'Kartu RFID atas nama siswa kelas 1-A hilang dan mohon dicetak ulang.', 'resolved', 'Kartu RFID baru sudah dicetak dan diserahkan ke wali kelas.'],
            ['HD-2026-003', 'Keuangan', 'normal', 'Konfirmasi bukti transfer SPP bulan November', 'Sudah melakukan transfer ke rekening BSI Yayasan, mohon verifikasi.', 'open', null],
        ];

        foreach ($tickets as [$code, $cat, $prio, $subj, $desc, $status, $resp]) {
            $hasResponse = $status !== 'open';
            $respondedAt = $hasResponse ? CarbonImmutable::now('Asia/Makassar')->subDay() : null;
            $respondedBy = $hasResponse ? $admin->id : null;
            HelpdeskTicket::query()->firstOrCreate(
                ['ticket_code' => $code],
                [
                    'unit_id' => $mi->id,
                    'reporter_user_id' => $admin->id,
                    'category' => $cat,
                    'priority' => $prio,
                    'subject' => $subj,
                    'description' => $desc,
                    'status' => $status,
                    'response' => $resp,
                    'responded_by' => $respondedBy,
                    'responded_at' => $respondedAt,
                ],
            );
        }
    }

    private function seedPpdb(Unit $mi, Unit $ra, AcademicYear $year, User $admin, User $treasurer): void
    {
        $waveMi1 = PpdbWave::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'academic_year_id' => $year->id, 'name' => 'Gelombang 1 (Reguler)'],
            [
                'quota' => 60,
                'form_fee' => 150_000,
                'requirements' => 'Fotokopi Akta Kelahiran, Kartu Keluarga, dan Ijazah TK/RA.',
                'is_active' => true,
            ],
        );
        $waveRa1 = PpdbWave::query()->firstOrCreate(
            ['unit_id' => $ra->id, 'academic_year_id' => $year->id, 'name' => 'Gelombang 1 RA'],
            [
                'quota' => 30,
                'form_fee' => 100_000,
                'requirements' => 'Fotokopi Akta Kelahiran dan Kartu Keluarga.',
                'is_active' => true,
            ],
        );

        $applicants = [
            ['PPDB-MI-2026-001', $mi->id, $waveMi1->id, 'Rayyan Al-Fatih', 'L', 'passed', 88, 90, true, 'Memenuhi syarat kelulusan seleksi.'],
            ['PPDB-MI-2026-002', $mi->id, $waveMi1->id, 'Khaira Azzahra', 'P', 'passed', 92, 89, true, 'Memenuhi syarat kelulusan seleksi.'],
            ['PPDB-MI-2026-003', $mi->id, $waveMi1->id, 'Fathan Al-Ghazali', 'L', 'pending', 80, null, true, null],
            ['PPDB-MI-2026-004', $mi->id, $waveMi1->id, 'Salma Nurul Iman', 'P', 'pending', null, null, false, null],
            ['PPDB-RA-2026-001', $ra->id, $waveRa1->id, 'Hana Humaira', 'P', 'passed', 85, 88, true, 'Memenuhi syarat kelulusan seleksi.'],
        ];

        $now = CarbonImmutable::now('Asia/Makassar');
        foreach ($applicants as $idx => [$regNo, $unitId, $waveId, $name, $gender, $decision, $acadScore, $intScore, $paid, $decisionNote]) {
            PpdbApplicant::query()->firstOrCreate(
                ['registration_number' => $regNo],
                [
                    'unit_id' => $unitId,
                    'ppdb_wave_id' => $waveId,
                    'name' => $name,
                    'gender' => $gender,
                    'birth_place' => 'Kolaka',
                    'birth_date' => '2020-0'.(($idx % 8) + 1).'-12',
                    'religion' => 'Islam',
                    'family_card_number' => '74010120200000'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
                    'address' => 'Jl. Merdeka No. '.($idx + 15).', Kolaka',
                    'father_name' => 'Ayah '.$name,
                    'father_occupation' => 'Wiraswasta',
                    'mother_name' => 'Ibu '.$name,
                    'mother_occupation' => 'Ibu Rumah Tangga',
                    'parent_phone' => '0813551100'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
                    'guardian_type' => 'father',
                    'status' => $paid ? PpdbApplicant::PAID : PpdbApplicant::REGISTERED,
                    'fee_amount' => $unitId === $mi->id ? 150_000 : 100_000,
                    'fee_paid_at' => $paid ? $now->subDays(3) : null,
                    'fee_received_by' => $paid ? $treasurer->id : null,
                    'academic_score' => $acadScore,
                    'interview_score' => $intScore,
                    'decision' => $decision,
                    'decision_note' => $decisionNote,
                    'created_by' => $admin->id,
                ],
            );
        }
    }

    private function seedWebsiteMenusAndSettings(): void
    {
        $menus = [
            ['Beranda', '/', 1],
            ['Profil', '/profil', 2],
            ['Program', '/program', 3],
            ['Berita', '/berita', 4],
            ['Agenda', '/agenda', 5],
            ['Galeri', '/galeri', 6],
            ['Unduhan', '/unduhan', 7],
        ];

        foreach ($menus as [$label, $url, $order]) {
            WebsiteMenu::query()->firstOrCreate(
                ['label' => $label, 'url' => $url],
                ['parent_id' => null, 'sort_order' => $order, 'open_new_tab' => false, 'is_active' => true],
            );
        }

        $settings = [
            SettingKey::City->value => 'Kolaka',
            SettingKey::SiteTitle->value => 'Yayasan Amal Jaya Berkah · Darul Istiqamah Kolaka',
            SettingKey::SiteDescription->value => 'Portal resmi Madrasah Ibtidaiyah (MI), Raudhatul Athfal (RA), dan TPQ Darul Istiqamah Kolaka.',
            SettingKey::SiteKeywords->value => 'madrasah kolaka, MI darul istiqamah, RA kolaka, TPQ kolaka',
            SettingKey::SiteWhatsapp->value => '62893221368721',
        ];

        foreach ($settings as $key => $val) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $val]);
        }
    }
}
