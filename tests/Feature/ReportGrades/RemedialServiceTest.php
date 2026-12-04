<?php

declare(strict_types=1);

use App\Domain\Grading\RemedialScoreCalculator;
use App\Enums\RemedialCapMode;
use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Enums\RemedialProgramStatus;
use App\Enums\ReportTerm;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\GradeSubmission;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\RemedialReportService;
use App\Services\ReportGrades\RemedialService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function t2101Fixture(): array
{
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true]);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id]);
    $subject = Subject::factory()->create(['unit_id' => $unit->id]);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);

    $otherTeacher = User::factory()->create();
    $otherTeacher->assignRole(Role::Teacher->value);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $assignment = TeachingAssignment::query()->create([
        'academic_year_id' => $year->id,
        'classroom_id' => $classroom->id,
        'subject_id' => $subject->id,
        'user_id' => $teacher->id,
    ]);

    $scope = AssessmentScope::query()->create([
        'teaching_assignment_id' => $assignment->id,
        'sequence' => 1,
        'summary' => 'Bilangan Bulat',
        'kktp' => 75,
        'include_in_mid' => true,
    ]);

    $below = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Siswa Remedial']);
    $above = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Siswa Tuntas']);
    $below->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    $above->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $below->id, 'score' => '60.00']);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $above->id, 'score' => '82.00']);

    return compact('unit', 'year', 'classroom', 'subject', 'teacher', 'otherTeacher', 'admin', 'assignment', 'scope', 'below', 'above');
}

test('keputusan guru menuntaskan siswa menjaga nilai tertinggi dan menghentikan saran remedial berikutnya', function (): void {
    $fx = t2101Fixture();
    $service = app(RemedialService::class);
    $data = ['term' => 'mid', 'component' => 'scope', 'assessment_scope_id' => $fx['scope']->id, 'method' => 'tes_tulis'];
    $program = $service->createProgram($fx['assignment'], $data, $fx['teacher']);
    $service->scoreParticipants($program, [[
        'participant_id' => $program->participants[0]->id,
        'status' => 'dinilai', 'remedial_score' => 55, 'mastery_override' => true,
    ]], $fx['teacher']);
    expect($program->participants[0]->fresh()->applied_score)->toBe('60.00')
        ->and($program->participants[0]->fresh()->mastery_override)->toBeTrue();
    expect(fn () => $service->createProgram($fx['assignment'], $data, $fx['teacher']))
        ->toThrow(ValidationException::class, 'Tidak ada peserta');
});

test('nilai mencapai KKTP otomatis tuntas walau keputusan lama belum tuntas', function (): void {
    $fx = t2101Fixture();
    $service = app(RemedialService::class);
    $data = ['term' => 'mid', 'component' => 'scope', 'assessment_scope_id' => $fx['scope']->id, 'method' => 'tes_tulis'];
    $program = $service->createProgram($fx['assignment'], $data, $fx['teacher']);
    $participant = $program->participants[0];
    $participant->forceFill(['mastery_override' => false])->save();
    $service->scoreParticipants($program, [[
        'participant_id' => $participant->id, 'status' => 'dinilai',
        'remedial_score' => 75, 'mastery_override' => false,
    ]], $fx['teacher']);
    expect($participant->fresh()->mastery_override)->toBeNull();
    $matrix = app(RemedialReportService::class)->classroomMatrix($fx['classroom'], ReportTerm::Mid);
    expect($matrix['rows'][0]['status_label'])->toBe('Tuntas');
    expect(fn () => $service->createProgram($fx['assignment'], $data, $fx['teacher']))
        ->toThrow(ValidationException::class, 'Tidak ada peserta');
});

test('kalkulator aturan nilai remedial tanpa batas dan batas KKTP tidak pernah menurunkan nilai', function (): void {
    // Mode tanpa_batas (bawaan klien)
    expect(RemedialScoreCalculator::appliedScore('60', '92', 75, RemedialCapMode::Unlimited))->toBe('92.00')
        ->and(RemedialScoreCalculator::appliedScore('60', '50', 75, RemedialCapMode::Unlimited))->toBe('60.00')
        ->and(RemedialScoreCalculator::appliedScore('60', null, 75, RemedialCapMode::Unlimited))->toBeNull();

    // Mode kktp
    expect(RemedialScoreCalculator::appliedScore('60', '92', 75, RemedialCapMode::Kktp))->toBe('75.00')
        ->and(RemedialScoreCalculator::appliedScore('60', '70', 75, RemedialCapMode::Kktp))->toBe('70.00')
        ->and(RemedialScoreCalculator::appliedScore('60', '55', 75, RemedialCapMode::Kktp))->toBe('60.00');

    // Nilai efektif terbesar dari beberapa percobaan
    expect(RemedialScoreCalculator::highestEffective('60', ['72.00', '88.00', '70.00']))->toBe('88.00');
});

test('buat program remedial otomatis mengambil siswa di bawah KKTP tanpa batas dua percobaan dan nilai asli utuh', function (): void {
    $fx = t2101Fixture();
    $service = app(RemedialService::class);

    // Percobaan ke-1
    $prog1 = $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::WrittenTest->value,
        'scheduled_on' => '2027-02-10',
        'instructions' => 'Kerjakan ulang latihan bab 1.',
    ], $fx['teacher']);

    expect($prog1->participants)->toHaveCount(1)
        ->and($prog1->participants[0]->student_id)->toBe($fx['below']->id)
        ->and($prog1->participants[0]->original_score)->toBe('60.00')
        ->and($prog1->participants[0]->attempt)->toBe(1);

    // Nilai percobaan ke-1 (masih di bawah KKTP: 70) -> tetap belum tuntas, nilai asli tetap 60
    $service->scoreParticipants($prog1, [
        ['participant_id' => $prog1->participants[0]->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 70],
    ], $fx['teacher']);

    expect($prog1->fresh()->status)->toBe(RemedialProgramStatus::Completed)
        ->and($prog1->participants[0]->fresh()->applied_score)->toBe('70.00')
        ->and(SummativeScore::query()->where('assessment_scope_id', $fx['scope']->id)->where('student_id', $fx['below']->id)->value('score'))->toBe('60.00');

    // Ubah pengaturan unit menjadi mode kktp -> percobaan ke-2 nilai 90 dibatasi ke 75
    $service->updateUnitCapMode($fx['unit'], RemedialCapMode::Kktp, $fx['admin']);
    $prog2 = $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::OralTest->value,
    ], $fx['teacher']);

    expect($prog2->participants[0]->attempt)->toBe(2);

    $service->scoreParticipants($prog2, [
        ['participant_id' => $prog2->participants[0]->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 90],
    ], $fx['teacher']);

    expect($prog2->participants[0]->fresh()->applied_score)->toBe('75.00');

    $prog3 = $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::Assignment->value,
        'student_ids' => [$fx['below']->id],
    ], $fx['teacher']);
    expect($prog3->participants[0]->attempt)->toBe(3);

    // Catat bimbingan tidak mengubah applied_score
    $service->recordGuidance($prog2->participants[0], 'Diberi bimbingan privat 2 kali.', $fx['teacher']);
    expect($prog2->participants[0]->fresh()->guidance_note)->toBe('Diberi bimbingan privat 2 kali.')
        ->and($prog2->participants[0]->fresh()->applied_score)->toBe('75.00')
        ->and(AuditLog::query()->where('action', 'remedial.guidance_recorded')->exists())->toBeTrue();
});

test('tidak hadir, keluarkan peserta beralasan, tolak saat terkirim/terkunci, dan tolak guru lain (IDOR)', function (): void {
    $fx = t2101Fixture();
    $service = app(RemedialService::class);

    // Guru lain ditolak
    expect(fn () => $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::Assignment->value,
    ], $fx['otherTeacher']))->toThrow(AuthorizationException::class);

    $prog = $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::Assignment->value,
    ], $fx['teacher']);

    $part = $prog->participants[0];

    // Tidak hadir -> applied_score null
    $service->scoreParticipants($prog, [
        ['participant_id' => $part->id, 'status' => RemedialParticipantStatus::Absent->value, 'note' => 'Sakit'],
    ], $fx['teacher']);
    expect($part->fresh()->status)->toBe(RemedialParticipantStatus::Absent)
        ->and($part->fresh()->applied_score)->toBeNull();

    // Keluarkan tanpa alasan ditolak, dengan alasan diterima
    expect(fn () => $service->excludeParticipant($part, '   ', $fx['teacher']))
        ->toThrow(ValidationException::class);
    $service->excludeParticipant($part, 'Pindah kelas', $fx['teacher']);
    expect($part->fresh()->status)->toBe(RemedialParticipantStatus::Excluded);

    // Terkirim -> tolak buat program
    GradeSubmission::query()->create([
        'teaching_assignment_id' => $fx['assignment']->id,
        'term' => ReportTerm::Mid->value,
        'submitted_by' => $fx['teacher']->id,
        'submitted_at' => now(),
    ]);
    expect(fn () => $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::Assignment->value,
    ], $fx['teacher']))->toThrow(ValidationException::class, 'sudah dikirim');

    // Hapus kiriman, pasang ReportLock -> tetap ditolak
    GradeSubmission::query()->delete();
    ReportLock::query()->create([
        'classroom_id' => $fx['classroom']->id,
        'term' => ReportTerm::Mid->value,
        'locked_by' => $fx['admin']->id,
        'locked_at' => now(),
    ]);
    expect(fn () => $service->createProgram($fx['assignment'], [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $fx['scope']->id,
        'method' => RemedialMethod::Assignment->value,
    ], $fx['teacher']))->toThrow(ValidationException::class, 'sudah dikunci');
});
