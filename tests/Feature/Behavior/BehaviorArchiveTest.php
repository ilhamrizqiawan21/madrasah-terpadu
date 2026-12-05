<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PointCategory;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\BehaviorRecord;
use App\Models\CounselingSession;
use App\Models\DisciplineFollowup;
use App\Models\DisciplineThreshold;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    app(FeatureFlags::class)->update([Feature::Behavior->value => true], $this->admin);
    $this->bk = User::factory()->create();
    $this->bk->assignRole(Role::Counselor->value);
    $this->oldYear = AcademicYear::factory()->create(['is_active' => false, 'starts_on' => '2025-07-14', 'ends_on' => '2026-06-30']);
    $this->year = AcademicYear::factory()->active()->create(['starts_on' => '2026-07-13', 'ends_on' => '2027-06-30']);
    $this->student = Student::factory()->for(Unit::factory()->create())->create(['name' => 'Siswa Arsip']);
    $this->oldRecord = BehaviorRecord::factory()->create(['student_id' => $this->student->id, 'academic_year_id' => $this->oldYear->id, 'category' => PointCategory::Violation, 'points' => 30]);
    BehaviorRecord::factory()->create(['student_id' => $this->student->id, 'academic_year_id' => $this->year->id, 'category' => PointCategory::GoodDeed, 'points' => 5]);
    $threshold = DisciplineThreshold::factory()->create(['points' => 25, 'action_name' => 'SP1']);
    DisciplineFollowup::query()->create([
        'student_id' => $this->student->id, 'academic_year_id' => $this->oldYear->id, 'discipline_threshold_id' => $threshold->id,
        'triggered_at' => '2026-03-01 08:00:00', 'status' => 'done', 'note' => 'Orang tua hadir', 'done_by' => $this->bk->id, 'done_at' => '2026-03-05 09:00:00',
    ]);
});

test('buku saku dan tindak lanjut bk membuka tahun ajaran lalu tanpa mengubah tahun aktif', function (): void {
    $this->actingAs($this->admin)->get(route('admin.behavior.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('viewingArchive', false)->has('years', 2));
    $this->actingAs($this->admin)->get(route('admin.behavior.index', ['year' => $this->oldYear->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $this->oldRecord->id)->where('viewingArchive', true));

    $this->actingAs($this->admin)->get(route('admin.behavior.discipline.index', ['status' => 'all']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('followups.data', 0));
    $this->actingAs($this->admin)->get(route('admin.behavior.discipline.index', ['status' => 'all', 'year' => $this->oldYear->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('followups.data.0.note', 'Orang tua hadir')->where('followups.data.0.done_at', '2026-03-05 09:00:00'));

    $this->actingAs($this->admin)->get(route('admin.behavior.index', ['year' => 999999]))->assertNotFound();
});

test('profil siswa menampilkan riwayat perilaku per tahun ajaran termasuk kasus yang sudah selesai', function (): void {
    $this->actingAs($this->admin)->get(route('admin.students.show', $this->student))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('behavior_history', 2)
            ->where('behavior_history.0.year_id', $this->year->id)->where('behavior_history.0.merit', 5)
            ->where('behavior_history.1.violation', 30)
            ->where('behavior_history.1.followups.0.action', 'SP1')
            ->where('behavior_history.1.followups.0.status', 'done'));
});

test('catatan konseling diarsipkan dengan alasan lalu bisa dikembalikan tanpa kehilangan isi', function (): void {
    $session = CounselingSession::query()->create([
        'student_id' => $this->student->id, 'academic_year_id' => $this->year->id, 'counselor_id' => $this->bk->id,
        'session_date' => '2026-11-02', 'kind' => 'individual', 'category' => 'discipline',
        'problem' => 'Sering terlambat', 'action' => 'Konseling individu', 'status' => 'open',
    ]);

    $this->actingAs($this->bk)->delete(route('admin.counseling.destroy', $session))->assertSessionHasErrors('reason');
    $this->actingAs($this->bk)->delete(route('admin.counseling.destroy', $session), ['reason' => 'Data ganda'])->assertSessionHasNoErrors();

    expect(CounselingSession::query()->find($session->id))->toBeNull();
    $archived = CounselingSession::onlyTrashed()->findOrFail($session->id);
    expect($archived->problem)->toBe('Sering terlambat')->and($archived->archive_reason)->toBe('Data ganda')->and($archived->archived_by)->toBe($this->bk->id);
    expect(AuditLog::query()->where('action', 'counseling.archived')->exists())->toBeTrue();

    $this->actingAs($this->bk)->get(route('admin.counseling.index', ['arsip' => 1]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('sessions.data.0.archive_reason', 'Data ganda'));
    $this->actingAs($this->bk)->get(route('admin.counseling.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0));

    $this->actingAs($this->bk)->post(route('admin.counseling.restore', $session->id))->assertSessionHasNoErrors();
    expect(CounselingSession::query()->find($session->id)?->archive_reason)->toBeNull();
});
