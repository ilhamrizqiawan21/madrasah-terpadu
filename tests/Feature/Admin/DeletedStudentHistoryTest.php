<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('riwayat keuangan siswa yang sudah dihapus tetap tampil dengan nama siswanya (ADR-042)', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $admin);

    $unit = Unit::factory()->create(['code' => 'MI']);
    $student = Student::factory()->for($unit)->create(['name' => 'Siswa Sudah Keluar']);
    $invoice = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => FeeType::factory()->create(['unit_id' => $unit->id])->id,
        'amount' => 150000,
    ]);
    $payment = app(ManualPaymentService::class)->receive($admin, $student, PaymentMethod::Cash, [
        ['invoice_id' => $invoice->id, 'amount' => 150000],
    ]);

    // Lunas, saldo 0: siswa boleh dihapus; riwayatnya tetap tersimpan.
    $student->delete();

    expect($payment->fresh()->student?->name)->toBe('Siswa Sudah Keluar')
        ->and($invoice->fresh()->student?->name)->toBe('Siswa Sudah Keluar');

    $this->actingAs($admin)->get(route('admin.cashier.index'))->assertOk()->assertSee('Siswa Sudah Keluar');
    $this->actingAs($admin)->get(route('admin.invoices.show', $invoice))->assertOk();
    $this->actingAs($admin)->get(route('admin.payments.receipt', $payment))->assertOk();
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
});

test('dompet siswa yang sudah dihapus tidak tampil di daftar dompet', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Wallet->value => true], $admin);

    $unit = Unit::factory()->create(['code' => 'MI']);
    $kept = Student::factory()->for($unit)->create(['name' => 'Masih Sekolah', 'status' => StudentStatus::Active]);
    $gone = Student::factory()->for($unit)->create(['name' => 'Sudah Dihapus', 'status' => StudentStatus::Active]);
    Wallet::query()->create(['student_id' => $kept->id, 'balance' => 0]);
    Wallet::query()->create(['student_id' => $gone->id, 'balance' => 0]);
    $gone->delete();

    $this->actingAs($admin)->get(route('admin.wallets.index'))
        ->assertOk()
        ->assertSee('Masih Sekolah')
        ->assertDontSee('Sudah Dihapus');
});

test('daftar siswa rombel hanya siswa aktif dan tanpa siswa terhapus', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create();
    $make = function (StudentStatus $status) use ($unit, $classroom, $year): Student {
        $s = Student::factory()->for($unit)->create(['status' => $status]);
        Enrollment::factory()->create(['student_id' => $s->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

        return $s;
    };
    $active = $make(StudentStatus::Active);
    $make(StudentStatus::Inactive);
    $make(StudentStatus::Moved);
    $make(StudentStatus::Active)->delete();

    expect(Enrollment::query()->where('classroom_id', $classroom->id)->count())->toBe(3)
        ->and(Enrollment::query()->activeStudents()->where('classroom_id', $classroom->id)->pluck('student_id')->all())->toBe([$active->id]);
});
