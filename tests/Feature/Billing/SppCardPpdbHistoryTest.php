<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\PpdbFlow;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-068: Kartu SPP menampilkan riwayat biaya formulir + uang pangkal PPDB siswa hasil konversi.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->treasurer);

    $this->unit = Unit::factory()->create(['code' => 'RA']);
    $this->student = Student::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Andi', 'nis' => 'RA-0002']);
    $wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2027-07-01'])->id,
        'name' => 'Gelombang I Inden',
        'quota' => 10,
        'form_fee' => 150000,
        'flow' => PpdbFlow::Staged,
        'is_active' => true,
    ]);

    $this->applicant = new PpdbApplicant;
    $this->applicant->forceFill([
        'unit_id' => $this->unit->id, 'ppdb_wave_id' => $wave->id, 'registration_number' => 'RA-0002',
        'name' => 'Andi', 'gender' => 'L', 'status' => PpdbApplicant::CONVERTED, 'decision' => 'passed',
        'fee_amount' => 150000, 'fee_paid_at' => now()->subMonth(), 'student_id' => $this->student->id, 'converted_at' => now(),
    ])->save();

    $this->bill = PpdbEntranceBill::query()->create([
        'ppdb_applicant_id' => $this->applicant->id, 'amount' => 2300000, 'entrance_amount' => 2300000,
        'entrance_lines' => [['name' => 'Dana Pengembangan', 'amount' => 2000000], ['name' => 'Baju olahraga', 'amount' => 300000]],
        'spp_amount' => 0, 'issued_at' => now()->subWeeks(3), 'due_at' => now()->addWeek(),
    ]);
    $this->bill->forceFill(['paid_at' => now()->subWeek()])->save();
});

test('kartu SPP menampilkan biaya formulir dan uang pangkal PPDB per komponen tanpa mengubah ringkasan tagihan', function (): void {
    $this->actingAs($this->treasurer)->get(route('admin.students.invoices', $this->student))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/billing/student-card')
            ->where('summary.total_billed', 0)
            ->where('summary.total_paid', 0)
            ->has('ppdb', 1)
            ->where('ppdb.0.registration_number', 'RA-0002')
            ->where('ppdb.0.wave_name', 'Gelombang I Inden')
            ->where('ppdb.0.fee.amount', 150000)
            ->where('ppdb.0.fee.method', 'Tunai di kantor')
            ->has('ppdb.0.entrance_bills', 1)
            ->where('ppdb.0.entrance_bills.0.amount', 2300000)
            ->where('ppdb.0.entrance_bills.0.lines.0.label', 'Dana Pengembangan')
            ->where('ppdb.0.entrance_bills.0.lines.1.amount', 300000)
            ->where('ppdb.0.entrance_bills.0.method', 'Tunai di kantor')
            ->where('ppdb.0.entrance_bills.0.voided', false));
});

test('pembayaran online PPDB menampilkan nomor order Midtrans', function (): void {
    $order = PaymentOrder::query()->forceCreate([
        'order_id' => 'PPD-TEST-1', 'purpose' => PaymentOrderPurpose::PpdbFee->value, 'ppdb_applicant_id' => $this->applicant->id,
        'gross_amount' => 150000, 'status' => PaymentOrderStatus::Paid->value, 'expires_at' => now()->addDay(),
        'paid_at' => now()->subMonth(), 'payment_type' => 'bank_transfer',
    ]);
    expect($order->exists)->toBeTrue();

    $this->actingAs($this->treasurer)->get(route('admin.students.invoices', $this->student))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ppdb.0.fee.method', 'Online (Midtrans · bank transfer)')
            ->where('ppdb.0.fee.reference', 'PPD-TEST-1'));
});

test('siswa tanpa riwayat PPDB tidak menampilkan bagian PPDB, dan cetak kartu tetap jalan', function (): void {
    $other = Student::factory()->create(['unit_id' => $this->unit->id]);
    $this->actingAs($this->treasurer)->get(route('admin.students.invoices', $other))
        ->assertInertia(fn (Assert $page) => $page->has('ppdb', 0));

    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.pdf', $this->student))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});
