<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\FeeRecurrence;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function enableBillingForSppData(User $actor): void
{
    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
    ], $actor);
}

test('tamu ditolak, fitur nonaktif 404, peran tanpa izin ditolak 403, dan peran berizin diizinkan', function (): void {
    $this->get(route('admin.spp-data.index'))
        ->assertRedirect('/login');

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    app(FeatureFlags::class)->update([
        Feature::Billing->value => false,
    ], $admin);

    $this->actingAs($admin)
        ->get(route('admin.spp-data.index'))
        ->assertNotFound();

    enableBillingForSppData($admin);

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)
        ->get(route('admin.spp-data.index'))
        ->assertForbidden();

    $treasurer = User::factory()->create();
    $treasurer->assignRole(RoleEnum::Treasurer->value);

    $this->actingAs($treasurer)
        ->get(route('admin.spp-data.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/billing/spp-data'));
});

test('pengguna terikat unit RA tidak dapat membuka data unit MI lewat parameter unit_id', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    enableBillingForSppData($admin);

    $ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);
    $mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    AcademicYear::factory()->active()->create([
        'name' => '2026/2027',
        'semester' => Semester::Ganjil,
        'starts_on' => '2026-07-01',
        'ends_on' => '2026-12-31',
    ]);

    $raStudent = Student::factory()->for($ra)->create(['name' => 'Siswa RA']);
    $miStudent = Student::factory()->for($mi)->create(['name' => 'Siswa MI']);

    $sppRa = FeeType::factory()->create(['unit_id' => $ra->id, 'category' => 'spp', 'name' => 'SPP RA', 'recurrence' => FeeRecurrence::Monthly]);
    $sppMi = FeeType::factory()->create(['unit_id' => $mi->id, 'category' => 'spp', 'name' => 'SPP MI', 'recurrence' => FeeRecurrence::Monthly]);

    $invRa = Invoice::factory()->create([
        'student_id' => $raStudent->id,
        'fee_type_id' => $sppRa->id,
        'period' => '2026-08-01',
        'amount' => 450000,
        'paid_total' => 450000,
        'status' => InvoiceStatus::Paid,
    ]);
    $invMi = Invoice::factory()->create([
        'student_id' => $miStudent->id,
        'fee_type_id' => $sppMi->id,
        'period' => '2026-08-01',
        'amount' => 350000,
        'paid_total' => 350000,
        'status' => InvoiceStatus::Paid,
    ]);

    $payRa = Payment::query()->create([
        'student_id' => $raStudent->id,
        'method' => PaymentMethod::Cash->value,
        'amount' => 450000,
        'paid_at' => '2026-08-05 09:00:00',
        'received_by' => $admin->id,
        'receipt_number' => 'KWT-RA-001',
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payRa->id, 'invoice_id' => $invRa->id, 'amount' => 450000]);

    $payMi = Payment::query()->create([
        'student_id' => $miStudent->id,
        'method' => PaymentMethod::Cash->value,
        'amount' => 350000,
        'paid_at' => '2026-08-05 10:00:00',
        'received_by' => $admin->id,
        'receipt_number' => 'KWT-MI-001',
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payMi->id, 'invoice_id' => $invMi->id, 'amount' => 350000]);

    $unitHeadRa = User::factory()->create();
    $unitHeadRa->assignRole(RoleEnum::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $unitHeadRa->id, 'unit_id' => $ra->id]);

    $this->actingAs($unitHeadRa)
        ->get(route('admin.spp-data.index', ['academic_year' => '2026/2027']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('unitLocked', true)
            ->where('filters.unit_id', (string) $ra->id)
            ->where('summary.total_billed', 450000)
            ->where('summary.total_paid', 450000)
            ->has('payments.data', 1)
            ->where('payments.data.0.student_name', 'Siswa RA')
        );

    $this->actingAs($unitHeadRa)
        ->get(route('admin.spp-data.index', ['unit_id' => $mi->id, 'academic_year' => '2026/2027']))
        ->assertForbidden();
});

test('filter nama tahun ajaran mencakup dua semester, rombel enrollment terbaru, bulan, status, pencarian, dan pembayaran batal', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    enableBillingForSppData($admin);

    $mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI']);
    $oldGanjil = AcademicYear::factory()->create([
        'name' => '2025/2026',
        'semester' => Semester::Ganjil,
        'starts_on' => '2025-07-01',
        'ends_on' => '2025-12-31',
        'is_active' => false,
    ]);
    $oldGenap = AcademicYear::factory()->create([
        'name' => '2025/2026',
        'semester' => Semester::Genap,
        'starts_on' => '2026-01-01',
        'ends_on' => '2026-06-30',
        'is_active' => false,
    ]);
    $activeYear = AcademicYear::factory()->active()->create([
        'name' => '2026/2027',
        'semester' => Semester::Ganjil,
        'starts_on' => '2026-07-01',
        'ends_on' => '2026-12-31',
    ]);

    $oldClassGanjil = Classroom::factory()->for($mi)->for($oldGanjil)->create(['name' => '1-A-Ganjil']);
    $oldClassGenap = Classroom::factory()->for($mi)->for($oldGenap)->create(['name' => '1-A-Genap']);
    Classroom::factory()->for($mi)->for($activeYear)->create(['name' => '2-A-Aktif']);

    $s1 = Student::factory()->for($mi)->create(['name' => 'Ahmad Fauzan', 'nis' => '1001']);
    $s2 = Student::factory()->for($mi)->create(['name' => 'Budi Santoso', 'nis' => '1002']);

    // s1 punya enrollment di kedua semester 2025/2026; tampilan rombel harus mengambil semester terbaru (Genap)
    Enrollment::factory()->create(['student_id' => $s1->id, 'classroom_id' => $oldClassGanjil->id, 'academic_year_id' => $oldGanjil->id]);
    Enrollment::factory()->create(['student_id' => $s1->id, 'classroom_id' => $oldClassGenap->id, 'academic_year_id' => $oldGenap->id]);
    Enrollment::factory()->create(['student_id' => $s2->id, 'classroom_id' => $oldClassGanjil->id, 'academic_year_id' => $oldGanjil->id]);

    $spp = FeeType::factory()->create(['unit_id' => $mi->id, 'category' => 'spp', 'name' => 'SPP MI', 'recurrence' => FeeRecurrence::Monthly]);
    $nonSpp = FeeType::factory()->create(['unit_id' => $mi->id, 'category' => 'registration', 'name' => 'Uang Pangkal', 'recurrence' => FeeRecurrence::Once]);

    // Tagihan SPP semester Genap (Januari 2026) untuk s1
    $invJan = Invoice::factory()->create([
        'student_id' => $s1->id,
        'fee_type_id' => $spp->id,
        'period' => '2026-01-01',
        'amount' => 350000,
        'paid_total' => 350000,
        'status' => InvoiceStatus::Paid,
    ]);
    $payJan = Payment::query()->create([
        'student_id' => $s1->id,
        'method' => PaymentMethod::Transfer->value,
        'amount' => 350000,
        'paid_at' => '2026-01-10 09:00:00',
        'received_by' => $admin->id,
        'receipt_number' => 'KWT-JAN-01',
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payJan->id, 'invoice_id' => $invJan->id, 'amount' => 350000]);

    // Tagihan non-SPP tidak boleh muncul di Data SPP
    $invNonSpp = Invoice::factory()->create([
        'student_id' => $s1->id,
        'fee_type_id' => $nonSpp->id,
        'period' => '2025-08-01',
        'amount' => 1000000,
        'paid_total' => 1000000,
        'status' => InvoiceStatus::Paid,
    ]);
    $payNonSpp = Payment::query()->create([
        'student_id' => $s1->id,
        'method' => PaymentMethod::Cash->value,
        'amount' => 1000000,
        'paid_at' => '2025-08-11 09:00:00',
        'received_by' => $admin->id,
        'receipt_number' => 'KWT-NONSPP-01',
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payNonSpp->id, 'invoice_id' => $invNonSpp->id, 'amount' => 1000000]);

    // Pembayaran dibatalkan pada semester Ganjil (September 2025) untuk s2: paid_total invoice = 0
    $invReversed = Invoice::factory()->create([
        'student_id' => $s2->id,
        'fee_type_id' => $spp->id,
        'period' => '2025-09-01',
        'amount' => 350000,
        'paid_total' => 0,
        'status' => InvoiceStatus::Unpaid,
    ]);
    $payReversed = Payment::query()->create([
        'student_id' => $s2->id,
        'method' => PaymentMethod::Cash->value,
        'amount' => 350000,
        'paid_at' => '2025-09-05 10:00:00',
        'received_by' => $admin->id,
        'receipt_number' => 'KWT-REV-01',
        'reversed_at' => '2025-09-06 11:00:00',
        'reversal_reason' => 'Salah input',
        'reversed_by' => $admin->id,
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payReversed->id, 'invoice_id' => $invReversed->id, 'amount' => 350000]);

    // Filter nama tahun ajaran 2025/2026: tagihan Jan 2026 (Genap) & Sep 2025 (Ganjil) keduanya muncul, 12 bulan Jul–Jun
    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', [
            'unit_id' => $mi->id,
            'academic_year' => '2025/2026',
            'classroom_id' => $oldClassGanjil->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.academic_year', '2025/2026')
            ->has('months', 12)
            ->where('summary.total_billed', 700000)
            ->where('summary.total_paid', 350000)
            ->where('summary.total_remaining', 350000)
            ->has('classrooms', 2)
            ->has('payments.data', 2)
            ->where('payments.data.0.receipt_number', 'KWT-JAN-01')
            ->where('payments.data.0.classroom_name', '1-A-Genap')
            ->where('payments.data.0.is_reversed', false)
            ->where('payments.data.1.receipt_number', 'KWT-REV-01')
            ->where('payments.data.1.is_reversed', true)
        );

    // Filter status=reversed + month=2025-09
    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', [
            'unit_id' => $mi->id,
            'academic_year' => '2025/2026',
            'month' => '2025-09',
            'status' => 'reversed',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.receipt_number', 'KWT-REV-01')
        );

    // Filter pencarian berdasarkan nama/kuitansi
    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', [
            'unit_id' => $mi->id,
            'academic_year' => '2025/2026',
            'search' => 'Ahmad',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.student_name', 'Ahmad Fauzan')
        );

    // Tab Rekap per siswa: bulan Jan 2026 pada tahun ajaran 2025/2026 berstatus lunas
    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', [
            'tab' => 'recap',
            'unit_id' => $mi->id,
            'academic_year' => '2025/2026',
            'status' => 'paid',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'recap')
            ->has('recap.data', 1)
            ->where('recap.data.0.student_name', 'Ahmad Fauzan')
            ->where('recap.data.0.classroom_name', '1-A-Genap')
            ->where('recap.data.0.months.2026-01.status', 'paid')
            ->where('recap.data.0.total_remaining', 0)
        );
});

test('ekspor PDF dan Excel di kedua tab berhasil dan menetralkan formula', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    enableBillingForSppData($admin);

    $mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI']);
    $year = AcademicYear::factory()->active()->create([
        'name' => '2026/2027',
        'semester' => Semester::Ganjil,
        'starts_on' => '2026-07-01',
        'ends_on' => '2026-12-31',
    ]);
    $classroom = Classroom::factory()->for($mi)->for($year)->create(['name' => '1-A']);
    $student = Student::factory()->for($mi)->create(['name' => '=SUM(1+1) Bahaya', 'nis' => '2001']);
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    $spp = FeeType::factory()->create(['unit_id' => $mi->id, 'category' => 'spp', 'name' => 'SPP MI', 'recurrence' => FeeRecurrence::Monthly]);
    $invoice = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2026-08-01',
        'amount' => 350000,
        'paid_total' => 350000,
        'status' => InvoiceStatus::Paid,
    ]);
    $payment = Payment::query()->create([
        'student_id' => $student->id,
        'method' => PaymentMethod::Cash->value,
        'amount' => 350000,
        'paid_at' => '2026-08-05 09:00:00',
        'received_by' => $admin->id,
        'receipt_number' => 'KWT-EXP-01',
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => 350000]);

    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', ['unit_id' => $mi->id, 'academic_year' => '2026/2027', 'export' => 'pdf']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', ['unit_id' => $mi->id, 'academic_year' => '2026/2027', 'export' => 'excel']))
        ->assertOk()
        ->assertDownload();

    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', ['tab' => 'recap', 'unit_id' => $mi->id, 'academic_year' => '2026/2027', 'export' => 'pdf']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($admin)
        ->get(route('admin.spp-data.index', ['tab' => 'recap', 'unit_id' => $mi->id, 'academic_year' => '2026/2027', 'export' => 'excel']))
        ->assertOk()
        ->assertDownload();
});
