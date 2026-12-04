<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $actor = User::factory()->create();
    app(FeatureFlags::class)->update([
        Feature::Assignments->value => true,
    ], $actor);
});

test('siswa dapat melihat tugas, mengunggah foto jawaban di portal siswa, dan guru melihat pratinjau gambar inline', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-A']);
    $otherClassroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-B']);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(RoleEnum::Teacher->value);

    $studentUser = User::factory()->create(['is_active' => true]);
    $studentUser->assignRole(RoleEnum::Student->value);
    $student = Student::factory()->for($unit)->create(['user_id' => $studentUser->id]);
    Enrollment::factory()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);

    $assignment = Assignment::query()->create([
        'subject_id' => $subject->id,
        'classroom_id' => $classroom->id,
        'teacher_id' => $teacher->id,
        'title' => 'PR Pecahan',
        'description' => 'Kerjakan halaman 12.',
        'due_at' => now()->addDay(),
    ]);

    $otherAssignment = Assignment::query()->create([
        'subject_id' => $subject->id,
        'classroom_id' => $otherClassroom->id,
        'teacher_id' => $teacher->id,
        'title' => 'Tugas Kelas Lain',
        'due_at' => now()->addDay(),
    ]);

    $this->actingAs($studentUser)
        ->get(route('student.assignments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/assignments')
            ->has('assignments', 1)
            ->where('assignments.0.title', 'PR Pecahan')
        );

    $photo = UploadedFile::fake()->image('jawaban-matematika.jpg', 800, 600);

    $this->actingAs($studentUser)
        ->post(route('student.assignments.submit', $assignment), [
            'file' => $photo,
            'note' => 'Sudah dikerjakan di buku tulis.',
        ])
        ->assertRedirect();

    $submission = AssignmentSubmission::query()
        ->where('assignment_id', $assignment->id)
        ->where('student_id', $student->id)
        ->firstOrFail();

    expect($submission->file_name)->toBe('jawaban-matematika.jpg')
        ->and($submission->note)->toBe('Sudah dikerjakan di buku tulis.')
        ->and(Storage::disk('local')->exists((string) $submission->file_path))->toBeTrue();

    // Tugas kelas lain ditolak 404.
    $this->actingAs($studentUser)
        ->post(route('student.assignments.submit', $otherAssignment), [
            'note' => 'Coba kumpul ke kelas lain',
        ])
        ->assertNotFound();

    // Halaman pengumpulan guru menandai is_image = true dan endpoint answer mendukung ?inline=1.
    $this->actingAs($teacher)
        ->get(route('admin.assignments.submissions', $assignment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/elearning/assignment-submissions')
            ->where('roster.0.has_file', true)
            ->where('roster.0.is_image', true)
            ->where('roster.0.file_name', 'jawaban-matematika.jpg')
        );

    $inlineResponse = $this->actingAs($teacher)
        ->get(route('admin.assignments.answer', ['assignment' => $assignment->id, 'student' => $student->id, 'inline' => 1]))
        ->assertOk();

    expect((string) $inlineResponse->headers->get('content-disposition'))->toStartWith('inline');
});
