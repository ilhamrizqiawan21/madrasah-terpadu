<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Models\AcademicYear;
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

/*
| Cakupan unit Keuangan Siswa (ADR-050 butir 8, audit 2026-12-12): pengguna terikat unit hanya melihat
| tagihan, kartu SPP, dan kuitansi siswa unitnya. Pengguna lintas unit (admin, bendahara yayasan) tidak berubah.
*/

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->admin);

    AcademicYear::factory()->active()->create([
        'name' => '2026/2027', 'semester' => Semester::Ganjil, 'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31',
    ]);

    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Uji']);
    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Uji']);

    foreach (['ra' => 450000, 'mi' => 350000] as $key => $amount) {
        $unit = $this->{$key};
        $student = Student::factory()->for($unit)->create(['name' => 'Siswa '.mb_strtoupper($key)]);
        $fee = FeeType::factory()->create(['unit_id' => $unit->id, 'category' => 'spp', 'name' => 'SPP '.mb_strtoupper($key)]);
        $invoice = Invoice::factory()->create([
            'student_id' => $student->id, 'fee_type_id' => $fee->id, 'amount' => $amount, 'paid_total' => $amount, 'status' => InvoiceStatus::Paid,
        ]);
        $payment = Payment::query()->create([
            'student_id' => $student->id, 'method' => PaymentMethod::Cash->value, 'amount' => $amount,
            'paid_at' => '2026-08-05 09:00:00', 'received_by' => $this->admin->id, 'receipt_number' => 'KWT-'.mb_strtoupper($key).'-001',
        ]);
        PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $amount]);

        $this->{$key.'Student'} = $student;
        $this->{$key.'Invoice'} = $invoice;
        $this->{$key.'Payment'} = $payment;
    }

    $this->unitHeadRa = User::factory()->create();
    $this->unitHeadRa->assignRole(RoleEnum::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $this->unitHeadRa->id, 'unit_id' => $this->ra->id]);
});

test('kepala unit hanya melihat tagihan unitnya di daftar tagihan', function (): void {
    $this->actingAs($this->unitHeadRa)
        ->get(route('admin.invoices.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $this->raInvoice->id)
            ->has('units', 1));

    $this->actingAs($this->unitHeadRa)
        ->get(route('admin.invoices.index', ['unit_id' => $this->mi->id]))
        ->assertForbidden();
});

test('kepala unit ditolak membuka tagihan, kartu tagihan, kartu SPP, dan kuitansi unit lain', function (): void {
    $this->actingAs($this->unitHeadRa);

    $this->get(route('admin.invoices.show', $this->miInvoice))->assertForbidden();
    $this->get(route('admin.students.invoices', $this->miStudent))->assertForbidden();
    $this->get(route('admin.spp-cards.pdf', $this->miStudent))->assertForbidden();
    $this->get(route('admin.payments.receipt', $this->miPayment))->assertForbidden();

    $this->get(route('admin.invoices.show', $this->raInvoice))->assertOk();
    $this->get(route('admin.students.invoices', $this->raStudent))->assertOk();
    $this->get(route('admin.payments.receipt', $this->raPayment))->assertOk();
});

test('bendahara yayasan dan admin tetap melihat semua unit (alur tidak berubah)', function (): void {
    $treasurer = User::factory()->create();
    $treasurer->assignRole(RoleEnum::Treasurer->value);

    foreach ([$treasurer, $this->admin] as $user) {
        $this->actingAs($user)
            ->get(route('admin.invoices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 2)->has('units', 2));

        $this->actingAs($user)
            ->get(route('admin.invoices.index', ['unit_id' => $this->mi->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1)->where('invoices.data.0.id', $this->miInvoice->id));

        $this->actingAs($user)->get(route('admin.invoices.show', $this->miInvoice))->assertOk();
        $this->actingAs($user)->get(route('admin.students.invoices', $this->miStudent))->assertOk();
        $this->actingAs($user)->get(route('admin.spp-cards.pdf', $this->miStudent))->assertOk();
        $this->actingAs($user)->get(route('admin.payments.receipt', $this->miPayment))->assertOk();
    }
});
