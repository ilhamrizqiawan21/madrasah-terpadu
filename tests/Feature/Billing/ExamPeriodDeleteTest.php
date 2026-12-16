<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamPeriod;
use App\Models\FeeType;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-083: periode ujian boleh dihapus selama masih draf dan belum punya riwayat.

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
        Feature::ExamEligibility->value => true,
    ], $this->admin);
});

it('deletes a draft exam period with its fee requirements and records an audit entry', function (): void {
    $period = ExamPeriod::factory()->create();
    $feeType = FeeType::factory()->for($period->unit)->create();
    $period->requirements()->create(['fee_type_id' => $feeType->id, 'invoice_scope' => 'all_open']);

    $this->actingAs($this->admin)
        ->delete(route('admin.exam-periods.destroy', $period))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(ExamPeriod::query()->whereKey($period->id)->exists())->toBeFalse()
        ->and(DB::table('exam_period_requirements')->where('exam_period_id', $period->id)->exists())->toBeFalse()
        ->and(FeeType::query()->whereKey($feeType->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'exam_period.deleted')->where('subject_id', $period->id)->exists())->toBeTrue();
});

it('refuses to delete an exam period that was activated', function (): void {
    $period = ExamPeriod::factory()->active()->create();

    $this->actingAs($this->admin)
        ->delete(route('admin.exam-periods.destroy', $period))
        ->assertSessionHasErrors('exam_period');

    expect(ExamPeriod::query()->whereKey($period->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'exam_period.deleted')->exists())->toBeFalse();
});

it('refuses to delete a draft exam period that has a dispensation, reminder or CBT exam', function (string $usage): void {
    $period = ExamPeriod::factory()->create();
    $student = Student::factory()->create();

    match ($usage) {
        'override' => DB::table('exam_eligibility_overrides')->insert([
            'exam_period_id' => $period->id, 'student_id' => $student->id, 'reason' => 'Uji',
            'granted_by' => $this->admin->id, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]),
        'reminder' => DB::table('exam_eligibility_reminders')->insert([
            'exam_period_id' => $period->id, 'student_id' => $student->id, 'sent_date' => now()->toDateString(),
            'kind' => 'h3', 'sent_at' => now(),
        ]),
        'exam' => Exam::factory()->create(['exam_period_id' => $period->id]),
    };

    $this->actingAs($this->admin)
        ->delete(route('admin.exam-periods.destroy', $period))
        ->assertSessionHasErrors('exam_period');

    expect(ExamPeriod::query()->whereKey($period->id)->exists())->toBeTrue()
        ->and(DB::table('exam_eligibility_overrides')->where('exam_period_id', $period->id)->count()
            + DB::table('exam_eligibility_reminders')->where('exam_period_id', $period->id)->count()
            + Exam::query()->where('exam_period_id', $period->id)->count())->toBe(1);
})->with(['override', 'reminder', 'exam']);

it('forbids deleting without the invoice issue permission', function (): void {
    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $period = ExamPeriod::factory()->create();

    $this->actingAs($teacher)
        ->delete(route('admin.exam-periods.destroy', $period))
        ->assertForbidden();

    expect(ExamPeriod::query()->whereKey($period->id)->exists())->toBeTrue();
});

it('limits unit-bound treasurers to exam periods of their own unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI']);
    $ra = Unit::factory()->create(['code' => 'RA']);
    $treasurer = User::factory()->create();
    $treasurer->assignRole(Role::Treasurer->value);
    StaffProfile::query()->create(['user_id' => $treasurer->id, 'unit_id' => $mi->id]);

    $own = ExamPeriod::factory()->create(['unit_id' => $mi->id]);
    $other = ExamPeriod::factory()->create(['unit_id' => $ra->id]);

    $this->actingAs($treasurer)->delete(route('admin.exam-periods.destroy', $other))->assertForbidden();
    $this->actingAs($treasurer)->delete(route('admin.exam-periods.destroy', $own))->assertRedirect();

    expect(ExamPeriod::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(ExamPeriod::query()->whereKey($other->id)->exists())->toBeTrue();
});

it('tells the page which exam periods can be deleted and why not', function (): void {
    $draft = ExamPeriod::factory()->create();
    $active = ExamPeriod::factory()->active()->create();

    $this->actingAs($this->admin)
        ->get(route('admin.exam-periods.index', ['unit' => 'all']))
        ->assertInertia(function (Assert $page) use ($draft, $active): void {
            $rows = collect($page->toArray()['props']['periods']['data'])->keyBy('id');

            expect($rows[$draft->id]['can_delete'])->toBeTrue()
                ->and($rows[$draft->id]['delete_block_reason'])->toBeNull()
                ->and($rows[$active->id]['delete_block_reason'])->toContain('pernah diaktifkan');
        });
});
