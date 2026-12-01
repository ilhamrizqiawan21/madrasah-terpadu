<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->treasurer);
    $unit = Unit::factory()->create(['code' => 'MI']);
    $fee = FeeType::factory()->create(['unit_id' => $unit->id, 'name' => 'SPP']);
    $this->ali = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Ali', 'nis' => '1001']);
    $this->budi = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Budi', 'nis' => '1002']);
    $this->inv = Invoice::factory()->create(['student_id' => $this->ali->id, 'fee_type_id' => $fee->id, 'amount' => 300_000, 'status' => InvoiceStatus::Unpaid]);
    $paid = Invoice::factory()->create(['student_id' => $this->budi->id, 'fee_type_id' => $fee->id, 'amount' => 100_000, 'status' => InvoiceStatus::Unpaid]);
    app(ManualPaymentService::class)->receive($this->treasurer, $this->budi, PaymentMethod::Cash, [['invoice_id' => $paid->id, 'amount' => 100_000]]);
    app(ManualPaymentService::class)->receive($this->treasurer, $this->ali, PaymentMethod::Transfer, [['invoice_id' => $this->inv->id, 'amount' => 120_000]]);
});

test('daftar kartu SPP menampilkan ringkasan per siswa dan bisa disaring yang belum lunas', function (): void {
    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/billing/spp-cards')
            ->has('rows.data', 2)
            ->where('rows.data.0.name', 'Ali')->where('rows.data.0.remaining', 180_000)->where('rows.data.0.open_count', 1)
            ->where('rows.data.1.remaining', 0));

    // "Tunggakan" = lewat jatuh tempo; jatuh tempo bawaan factory (tanggal 10 bulan ini) membuat tes bergantung tanggal.
    $this->inv->forceFill(['due_date' => now()->subDays(3)->toDateString()])->save();

    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.index', ['arrears' => 1, 'search' => '100']))
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Ali'));
});

test('kartu per siswa memuat riwayat pembayaran dan bisa dicetak; peran tanpa izin ditolak', function (): void {
    $this->actingAs($this->treasurer)->get(route('admin.students.invoices', $this->ali))
        ->assertInertia(fn (Assert $page) => $page->component('admin/billing/student-card')
            ->has('payments', 1)->where('payments.0.amount', 120_000));

    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.pdf', $this->ali))->assertOk()->assertHeader('content-type', 'application/pdf');

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.spp-cards.index'))->assertForbidden();
});

test('tab status memisahkan menunggak dan lunas, rekap bisa dicetak', function (): void {
    $this->inv->update(['due_date' => now('Asia/Makassar')->subDays(3)->toDateString()]);

    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.index', ['status' => 'overdue']))
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Ali')
            ->where('counts.overdue', 1)->where('counts.paid', 1)->where('counts.all', 2));
    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.index', ['status' => 'paid']))
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Budi'));
    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.recap'))->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('bayar cepat massal melunasi sisa tagihan satu pos biaya untuk banyak siswa', function (): void {
    $fee = $this->inv->fee_type_id;
    $cici = Student::factory()->create(['unit_id' => $this->ali->unit_id, 'name' => 'Cici', 'nis' => '1003']);
    $other = Invoice::factory()->create(['student_id' => $cici->id, 'fee_type_id' => $fee, 'amount' => 250_000, 'status' => InvoiceStatus::Unpaid]);

    $this->actingAs($this->treasurer)->get(route('admin.spp-cards.index', ['bulk_fee' => $fee]))
        ->assertInertia(fn (Assert $page) => $page->has('bulk', 2)->where('bulk.0.name', 'Ali')->where('bulk.0.amount', 180_000));

    $this->actingAs($this->treasurer)->post(route('admin.spp-cards.bulk-pay'), [
        'fee_type_id' => $fee, 'student_ids' => [$this->ali->id, $cici->id], 'method' => 'cash',
    ])->assertSessionHasNoErrors();

    expect($this->inv->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($other->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(Payment::query()->whereIn('student_id', [$this->ali->id, $cici->id])->count())->toBe(3);

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->post(route('admin.spp-cards.bulk-pay'), ['fee_type_id' => $fee, 'student_ids' => [$cici->id], 'method' => 'cash'])->assertForbidden();
});
