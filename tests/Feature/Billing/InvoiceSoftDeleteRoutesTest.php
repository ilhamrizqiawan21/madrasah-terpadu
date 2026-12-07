<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Billing\InvoiceDeletionService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create(['is_active' => true]);
    $this->treasurer->assignRole(Role::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->treasurer);
});

test('tamu dan peran tanpa izin adjust ditolak menghapus atau memulihkan tagihan', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id]);
    $student = Student::factory()->create(['unit_id' => $unit->id]);
    $invoice = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id]);

    $this->delete("/admin/keuangan/tagihan/{$invoice->id}", ['reason' => 'Uji'])
        ->assertRedirect(route('login'));
    $this->post("/admin/keuangan/tagihan/{$invoice->id}/pulihkan")
        ->assertRedirect(route('login'));

    $unitHead = User::factory()->create(['is_active' => true]);
    $unitHead->assignRole(Role::UnitHead->value);

    $this->actingAs($unitHead)
        ->delete("/admin/keuangan/tagihan/{$invoice->id}", ['reason' => 'Uji'])
        ->assertForbidden();
    $this->actingAs($unitHead)
        ->post("/admin/keuangan/tagihan/{$invoice->id}/pulihkan")
        ->assertForbidden();
});

test('bendahara dapat menghapus tagihan ke tempat sampah melihat tab tempat sampah dan memulihkannya lewat rute', function (): void {
    $unit = Unit::factory()->create(['code' => 'RA']);
    AcademicYear::factory()->create(['is_active' => true, 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
    $spp = FeeType::factory()->create(['unit_id' => $unit->id, 'name' => 'SPP RA']);
    $student = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Andi', 'nis' => 'RA-0002']);

    $jan = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-01-01',
        'description' => 'SPP RA — Januari 2027',
        'amount' => 500_000,
        'status' => InvoiceStatus::Cancelled,
        'cancelled_reason' => 'Salah tarif',
    ]);

    $paid = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-02-01',
        'description' => 'SPP RA — Februari 2027',
        'amount' => 500_000,
        'status' => InvoiceStatus::Unpaid,
    ]);
    app(ManualPaymentService::class)->receive(
        $this->treasurer,
        $student,
        PaymentMethod::Cash,
        [['invoice_id' => $paid->id, 'amount' => 500_000]],
    );

    // Validasi alasan wajib
    $this->actingAs($this->treasurer)
        ->delete(route('admin.invoices.destroy', $jan), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    // Tagihan lunas ditolak
    $this->actingAs($this->treasurer)
        ->delete(route('admin.invoices.destroy', $paid), ['reason' => 'Coba hapus lunas'])
        ->assertSessionHasErrors('invoice');

    // Daftar tagihan aktif tidak mengalami lazy-loading error
    $this->actingAs($this->treasurer)
        ->get(route('admin.invoices.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/billing/invoices')
            ->where('showingTrashed', false)
            ->where('canAdjust', true)
            ->has('invoices.data', 2));

    // Kartu SPP menampilkan kelayakan hapus per baris
    $this->actingAs($this->treasurer)
        ->get(route('admin.students.invoices', $student))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/billing/student-card')
            ->where('canAdjust', true)
            ->has('invoices', 2));

    // Hapus Januari ke Tempat Sampah
    $this->actingAs($this->treasurer)
        ->delete(route('admin.invoices.destroy', $jan), ['reason' => 'Nominal salah, akan diterbitkan ulang'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Invoice::query()->find($jan->id))->toBeNull();

    // Tab Tempat Sampah & halaman detail tagihan terhapus tampil lengkap
    $this->actingAs($this->treasurer)
        ->get(route('admin.invoices.index', ['trashed' => '1']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/billing/invoices')
            ->where('showingTrashed', true)
            ->where('trashedCount', 1)
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $jan->id)
            ->where('invoices.data.0.delete_reason', 'Nominal salah, akan diterbitkan ulang')
            ->where('invoices.data.0.can_restore', true));

    $this->actingAs($this->treasurer)
        ->get(route('admin.invoices.show', $jan->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/billing/invoice-show')
            ->where('invoice.id', $jan->id)
            ->where('invoice.delete_reason', 'Nominal salah, akan diterbitkan ulang')
            ->where('eligibility.can_restore', true));

    // Pulihkan kembali dari Tempat Sampah
    $this->actingAs($this->treasurer)
        ->post(route('admin.invoices.restore', $jan->id), ['reason' => 'Batal terbit ulang'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Invoice::query()->find($jan->id))->not->toBeNull();

    // Jika dihapus lalu periode diterbitkan ulang, restore ditolak lewat rute
    app(InvoiceDeletionService::class)->softDelete($this->treasurer, $jan->fresh(), 'Hapus lagi');
    Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'period' => '2027-01-01',
        'amount' => 250_000,
    ]);

    $this->actingAs($this->treasurer)
        ->post(route('admin.invoices.restore', $jan->id))
        ->assertSessionHasErrors('invoice');
});
