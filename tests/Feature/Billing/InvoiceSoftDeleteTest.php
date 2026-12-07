<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\FeeRecurrence;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\PaymentReviewReason;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Enums\TransferProofStatus;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CooperativeProduct;
use App\Models\CooperativeSale;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\ProductCategory;
use App\Models\Student;
use App\Models\TransferProof;
use App\Models\Unit;
use App\Models\User;
use App\Services\Billing\BillingRunService;
use App\Services\Billing\InvoiceAdjustmentService;
use App\Services\Billing\InvoiceDeletionService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Billing\PaymentReversalService;
use App\Services\Dashboard\FoundationModulesService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create(['is_active' => true]);
    $this->treasurer->assignRole(Role::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->treasurer);
});

test('tagihan belum dibayar dan tagihan dibatalkan tanpa transaksi uang dapat di-soft-delete lalu periode bisa diterbitkan ulang', function (): void {
    $unit = Unit::factory()->create(['code' => 'RA']);
    AcademicYear::factory()->create([
        'is_active' => true,
        'starts_on' => '2026-07-01',
        'ends_on' => '2027-06-30',
    ]);
    $spp = FeeType::factory()->create([
        'unit_id' => $unit->id,
        'name' => 'SPP RA',
        'category' => FeeType::CATEGORY_SPP,
        'recurrence' => FeeRecurrence::Monthly,
        'default_amount' => 250_000,
    ]);
    $student = Student::factory()->create(['unit_id' => $unit->id, 'status' => StudentStatus::Active]);

    $january = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-01-01',
        'description' => 'SPP RA — Januari 2027',
        'amount' => 500_000,
        'paid_total' => 0,
        'status' => InvoiceStatus::Unpaid,
    ]);

    // Klien membatalkan dulu lalu menghapus ke recycle bin
    app(InvoiceAdjustmentService::class)->cancel($this->treasurer, $january, 'Salah nominal');
    $january->refresh();

    $deletion = app(InvoiceDeletionService::class);
    expect($deletion->eligibility($january)['can_delete'])->toBeTrue();

    $deleted = $deletion->softDelete($this->treasurer, $january, 'Hapus untuk terbitkan nominal baru 250rb');
    expect($deleted->trashed())->toBeTrue()
        ->and($deleted->deleted_by)->toBe($this->treasurer->id)
        ->and($deleted->delete_reason)->toBe('Hapus untuk terbitkan nominal baru 250rb')
        ->and(Invoice::query()->find($january->id))->toBeNull()
        ->and(Invoice::withTrashed()->find($january->id))->not->toBeNull();

    $audit = AuditLog::query()->where('action', 'invoice.soft_deleted')->where('subject_id', $january->id)->first();
    expect($audit)->not->toBeNull();

    // Terbitkan ulang Januari 2027 dengan nominal baru 250.000 via BillingRunService
    $billingRun = app(BillingRunService::class);
    $preview = $billingRun->preview([
        'fee_type_id' => $spp->id,
        'target_type' => 'students',
        'student_ids' => [$student->id],
        'period_from' => '2027-01',
        'period_to' => '2027-01',
        'due_day' => 10,
        'amount' => 250_000,
    ]);
    expect($preview['summary']['will_create'])->toBe(1);

    $billingRun->execute($this->treasurer, [
        'fee_type_id' => $spp->id,
        'target_type' => 'students',
        'student_ids' => [$student->id],
        'period_from' => '2027-01',
        'period_to' => '2027-01',
        'due_day' => 10,
        'amount' => 250_000,
    ]);

    $reissued = Invoice::query()->where('student_id', $student->id)->whereDate('period', '2027-01-01')->first();
    expect($reissued)->not->toBeNull()
        ->and($reissued->id)->not->toBe($january->id)
        ->and($reissued->amount)->toBe(250_000);
});

test('alasan penghapusan wajib diisi', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id]);
    $student = Student::factory()->create(['unit_id' => $unit->id]);
    $invoice = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id]);

    expect(fn () => app(InvoiceDeletionService::class)->softDelete($this->treasurer, $invoice, '   '))
        ->toThrow(ValidationException::class);
});

test('penghapusan ditolak bila tagihan sudah dibayar punya alokasi order midtrans aktif bukti transfer aktif atau transaksi koperasi', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id]);
    $student = Student::factory()->create(['unit_id' => $unit->id]);
    $guardian = Guardian::factory()->create();
    $deletion = app(InvoiceDeletionService::class);

    // 1. Tagihan dibayar sebagian
    $partial = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-02-01',
        'amount' => 300_000,
    ]);
    $payment = app(ManualPaymentService::class)->receive(
        $this->treasurer,
        $student,
        PaymentMethod::Cash,
        [['invoice_id' => $partial->id, 'amount' => 100_000]],
    );
    expect($deletion->eligibility($partial->fresh())['can_delete'])->toBeFalse();
    expect(fn () => $deletion->softDelete($this->treasurer, $partial, 'Coba hapus'))
        ->toThrow(ValidationException::class);

    // Setelah dibalikkan pun tetap punya riwayat payment_allocations sehingga tidak boleh dihapus
    app(PaymentReversalService::class)->reverse($this->treasurer, $payment, 'Batal uji');
    expect($deletion->eligibility($partial->fresh())['can_delete'])->toBeFalse();

    // 2. Order Midtrans pending
    $withOrder = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-03-01',
        'amount' => 300_000,
    ]);
    $order = PaymentOrder::query()->create([
        'order_id' => 'INV-01TESTPENDING00000000001',
        'purpose' => PaymentOrderPurpose::Invoices,
        'student_id' => $student->id,
        'guardian_id' => $guardian->id,
        'gross_amount' => 300_000,
        'status' => PaymentOrderStatus::Pending,
        'expires_at' => now()->addHours(24),
    ]);
    PaymentOrderItem::query()->create([
        'payment_order_id' => $order->id,
        'invoice_id' => $withOrder->id,
        'description' => $withOrder->description,
        'amount' => 300_000,
    ]);
    expect($deletion->eligibility($withOrder)['can_delete'])->toBeFalse();

    // 3. Bukti transfer pending
    $withProof = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-04-01',
        'amount' => 300_000,
    ]);
    TransferProof::query()->create([
        'invoice_id' => $withProof->id,
        'student_id' => $student->id,
        'guardian_id' => $guardian->id,
        'amount' => 300_000,
        'proof_path' => 'proofs/test.jpg',
        'status' => TransferProofStatus::Pending,
    ]);
    expect($deletion->eligibility($withProof)['can_delete'])->toBeFalse();

    // 4. Transaksi koperasi
    $withCoop = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-05-01',
        'amount' => 150_000,
    ]);
    $category = ProductCategory::query()->create(['unit_id' => $unit->id, 'module' => 'cooperative', 'name' => 'Seragam']);
    $product = CooperativeProduct::query()->create([
        'unit_id' => $unit->id,
        'product_category_id' => $category->id,
        'name' => 'Seragam',
        'size' => 'M',
        'price' => 150_000,
        'stock' => 10,
        'is_active' => true,
    ]);
    CooperativeSale::query()->create([
        'unit_id' => $unit->id,
        'cooperative_product_id' => $product->id,
        'student_id' => $student->id,
        'product_name' => 'Seragam',
        'product_size' => 'M',
        'qty' => 1,
        'unit_price' => 150_000,
        'total' => 150_000,
        'payment_method' => 'invoice',
        'invoice_id' => $withCoop->id,
        'sold_by' => $this->treasurer->id,
        'sold_at' => now(),
    ]);
    expect($deletion->eligibility($withCoop)['can_delete'])->toBeFalse();
});

test('pulihkan tagihan dari recycle bin berhasil bila periode kosong dan ditolak bila sudah diterbitkan ulang', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id]);
    $student = Student::factory()->create(['unit_id' => $unit->id]);
    $deletion = app(InvoiceDeletionService::class);

    $old = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-06-01',
        'amount' => 300_000,
    ]);

    $deletion->softDelete($this->treasurer, $old, 'Hapus uji');
    expect($deletion->eligibility($old->fresh())['can_restore'])->toBeTrue();

    // Pulihkan sebelum terbit ulang -> berhasil
    $restored = $deletion->restore($this->treasurer, $old->fresh(), 'Ternyata masih dipakai');
    expect($restored->trashed())->toBeFalse()
        ->and($restored->deleted_by)->toBeNull()
        ->and($restored->delete_reason)->toBeNull()
        ->and(AuditLog::query()->where('action', 'invoice.restored')->where('subject_id', $old->id)->exists())->toBeTrue();

    // Soft delete lagi, lalu buat tagihan aktif baru untuk periode sama -> restore harus ditolak
    $deletion->softDelete($this->treasurer, $restored, 'Hapus lagi');
    Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-06-01',
        'amount' => 250_000,
    ]);

    expect($deletion->eligibility($restored->fresh())['can_restore'])->toBeFalse();
    expect(fn () => $deletion->restore($this->treasurer, $restored->fresh()))
        ->toThrow(ValidationException::class);
});

test('tagihan di recycle bin tidak dihitung pada ringkasan piutang yayasan', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id]);
    $student = Student::factory()->create(['unit_id' => $unit->id, 'status' => StudentStatus::Active]);

    $active = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2026-08-01',
        'due_date' => '2026-08-10',
        'amount' => 200_000,
        'status' => InvoiceStatus::Unpaid,
    ]);
    $trashed = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2026-09-01',
        'due_date' => '2026-09-10',
        'amount' => 300_000,
        'status' => InvoiceStatus::Unpaid,
    ]);

    app(InvoiceDeletionService::class)->softDelete($this->treasurer, $trashed, 'Salah nominal');

    $summary = app(FoundationModulesService::class)->cash($unit, CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'));
    expect($summary['receivables'])->toBe(200_000);
});

test('webhook midtrans terlambat pada order kedaluwarsa untuk tagihan terhapus masuk ke tinjauan overpaid tanpa melunasi tagihan terhapus', function (): void {
    config([
        'services.midtrans.server_key' => 'SB-Mid-server-TEST-SOFTDEL',
        'services.midtrans.is_production' => false,
    ]);

    $unit = Unit::factory()->create(['code' => 'MI']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id]);
    $student = Student::factory()->create(['unit_id' => $unit->id]);
    $guardian = Guardian::factory()->create();

    $invoice = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-08-01',
        'amount' => 300_000,
        'status' => InvoiceStatus::Unpaid,
    ]);

    $order = PaymentOrder::query()->create([
        'order_id' => 'INV-01EXPIREDSOFTDEL0000001',
        'purpose' => PaymentOrderPurpose::Invoices,
        'student_id' => $student->id,
        'guardian_id' => $guardian->id,
        'gross_amount' => 300_000,
        'status' => PaymentOrderStatus::Expired,
        'expires_at' => now()->subHour(),
    ]);
    PaymentOrderItem::query()->create([
        'payment_order_id' => $order->id,
        'invoice_id' => $invoice->id,
        'description' => $invoice->description,
        'amount' => 300_000,
    ]);

    app(InvoiceDeletionService::class)->softDelete($this->treasurer, $invoice, 'Dihapus setelah order kedaluwarsa');

    Http::fake([
        'https://api.sandbox.midtrans.com/v2/INV-01EXPIREDSOFTDEL0000001/status' => Http::response([
            'status_code' => '200',
            'order_id' => 'INV-01EXPIREDSOFTDEL0000001',
            'transaction_status' => 'settlement',
            'gross_amount' => '300000.00',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-softdel-1',
        ]),
    ]);

    $this->postJson('/webhooks/midtrans', [
        'order_id' => 'INV-01EXPIREDSOFTDEL0000001',
        'status_code' => '200',
        'gross_amount' => '300000.00',
        'transaction_status' => 'settlement',
        'signature_key' => hash('sha512', 'INV-01EXPIREDSOFTDEL0000001'.'200'.'300000.00'.'SB-Mid-server-TEST-SOFTDEL'),
    ])->assertOk();

    $order->refresh();
    $deletedInvoice = Invoice::withTrashed()->findOrFail($invoice->id);

    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->review_reason)->toBe(PaymentReviewReason::Overpaid)
        ->and($deletedInvoice->trashed())->toBeTrue()
        ->and($deletedInvoice->paid_total)->toBe(0);
});
