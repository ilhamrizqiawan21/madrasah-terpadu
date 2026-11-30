<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Enums\Role as RoleEnum;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->student = Student::factory()->for($this->unit)->create(['name' => 'Aisyah']);
});

test('hapus siswa = soft delete, kartu dicabut, tercatat di audit; hanya pengelola siswa', function (): void {
    $card = StudentCard::query()->create(['student_id' => $this->student->id, 'kind' => 'qr', 'token_hash' => hash('sha256', 'x'), 'issued_at' => now()]);
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)->delete(route('admin.students.destroy', $this->student))->assertForbidden();

    $this->actingAs($this->admin)->delete(route('admin.students.destroy', $this->student))->assertSessionHasNoErrors();
    expect(Student::query()->find($this->student->id))->toBeNull()
        ->and(Student::withTrashed()->find($this->student->id))->not->toBeNull()
        ->and($card->refresh()->revoked_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'deleted', 'subject_id' => $this->student->id]);
});

test('siswa dengan saldo kantin atau tagihan belum lunas tidak bisa dihapus', function (): void {
    $wallet = Wallet::query()->create(['student_id' => $this->student->id, 'balance' => 5000]);
    $this->actingAs($this->admin)->delete(route('admin.students.destroy', $this->student))->assertSessionHasErrors('delete');

    $wallet->forceFill(['balance' => 0])->save();
    $invoice = Invoice::factory()->create(['student_id' => $this->student->id, 'status' => InvoiceStatus::Unpaid]);
    $this->actingAs($this->admin)->delete(route('admin.students.destroy', $this->student))->assertSessionHasErrors('delete');

    $invoice->forceFill(['status' => InvoiceStatus::Paid])->save();
    $this->actingAs($this->admin)->delete(route('admin.students.destroy', $this->student))->assertSessionHasNoErrors();
    expect(Student::query()->count())->toBe(0);
});

test('wali yang masih terhubung ke siswa ditolak; setelah lepas, wali dan akunnya dihapus', function (): void {
    $guardian = Guardian::factory()->linkedTo($this->student)->create(['name' => 'Bu Rina']);
    $userId = $guardian->user_id;

    $this->actingAs($this->admin)->delete(route('admin.guardians.destroy', $guardian))->assertSessionHasErrors('delete');

    $guardian->students()->detach();
    $this->actingAs($this->admin)->delete(route('admin.guardians.destroy', $guardian))->assertSessionHasNoErrors();
    expect(Guardian::query()->find($guardian->id))->toBeNull()
        ->and(User::query()->find($userId))->toBeNull()
        ->and(User::withTrashed()->find($userId)->is_active)->toBeFalse();
});

test('akun wali yang juga akun staf tidak ikut dihapus', function (): void {
    $staff = User::factory()->create();
    $staff->assignRole(RoleEnum::Teacher->value);
    $guardian = Guardian::factory()->create(['user_id' => $staff->id]);

    $this->actingAs($this->admin)->delete(route('admin.guardians.destroy', $guardian))->assertSessionHasNoErrors();
    expect(Guardian::query()->find($guardian->id))->toBeNull()
        ->and($staff->refresh()->is_active)->toBeTrue();
});
