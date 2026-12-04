<?php

declare(strict_types=1);

use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Enums\ReportTerm;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\RemedialNotification;
use App\Services\ReportGrades\RemedialService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
});

test('portal wali dan siswa menampilkan kartu remedial hanya untuk anaknya sendiri, tersembunyi bila kosong, dan notifikasi tidak memuat nilai asli', function (): void {
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true, 'starts_on' => now()->subMonths(2)->toDateString()]);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id]);
    $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'Matematika']);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);

    $guardianUserA = User::factory()->create();
    $guardianUserA->assignRole(Role::Guardian->value);
    $guardianA = Guardian::factory()->create(['user_id' => $guardianUserA->id]);

    $guardianUserB = User::factory()->create();
    $guardianUserB->assignRole(Role::Guardian->value);
    $guardianB = Guardian::factory()->create(['user_id' => $guardianUserB->id]);

    $studentUserA = User::factory()->create();
    $studentUserA->assignRole(Role::Student->value);

    $studentA = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Hasan', 'user_id' => $studentUserA->id]);
    $studentB = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Husein']);
    $studentA->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    $studentB->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    $guardianA->students()->attach($studentA->id, ['relation' => 'ayah', 'is_primary' => true]);
    $guardianB->students()->attach($studentB->id, ['relation' => 'ayah', 'is_primary' => true]);

    $assignment = TeachingAssignment::query()->create([
        'academic_year_id' => $year->id,
        'classroom_id' => $classroom->id,
        'subject_id' => $subject->id,
        'user_id' => $teacher->id,
    ]);
    $scope = AssessmentScope::query()->create([
        'teaching_assignment_id' => $assignment->id,
        'sequence' => 1,
        'summary' => 'Bangun Ruang',
        'kktp' => 75,
        'include_in_mid' => true,
    ]);

    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $studentA->id, 'score' => '48.00']);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $studentB->id, 'score' => '88.00']);

    // Sebelum remedial: daftar remedial kosong (kartu tersembunyi)
    $this->actingAs($guardianUserA)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('remedials', 0));

    // Buat program remedial -> notifikasi jadwal terkirim sekali ke wali A (tanpa nilai asli 48)
    $service = app(RemedialService::class);
    $prog = $service->createProgram($assignment, [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $scope->id,
        'method' => RemedialMethod::WrittenTest->value,
        'scheduled_on' => now()->addDays(2)->toDateString(),
    ], $teacher);

    Notification::assertSentToTimes($guardianUserA, RemedialNotification::class, 1);
    Notification::assertSentTo($guardianUserA, RemedialNotification::class, function (RemedialNotification $n) use ($guardianUserA): bool {
        return ! str_contains($n->body($guardianUserA), '48');
    });
    Notification::assertNotSentTo($guardianUserB, RemedialNotification::class);

    // Wali A & Siswa A melihat kartu remedial; Wali B tetap kosong
    $this->actingAs($guardianUserA)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('remedials', 1)->where('remedials.0.subject', 'Matematika'));

    $this->actingAs($studentUserA)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('remedials', 1)->where('remedials.0.status', 'menunggu'));

    $this->actingAs($guardianUserB)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('remedials', 0));

    // Nilai peserta -> notifikasi hasil terkirim sekali lagi (total 2), simpan ulang tidak mengirim notifikasi ganda
    $part = $prog->participants()->firstOrFail();
    $service->scoreParticipants($prog, [
        ['participant_id' => $part->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 84],
    ], $teacher);
    $service->scoreParticipants($prog, [
        ['participant_id' => $part->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 86],
    ], $teacher);

    Notification::assertSentToTimes($guardianUserA, RemedialNotification::class, 2);
});
