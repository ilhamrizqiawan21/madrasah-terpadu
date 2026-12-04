<?php

declare(strict_types=1);

use App\Enums\ExamQuestionType;
use App\Enums\ExamStatus;
use App\Enums\Role as RoleEnum;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('paket soal ujian di bank soal dapat dihapus bila belum memiliki sesi dan ditolak jika sudah ada sesi', function (): void {
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $unit = Unit::factory()->create();
    $subject = Subject::factory()->for($unit)->create();

    $draftExam = Exam::factory()->for($subject)->create([
        'status' => ExamStatus::Draft,
        'created_by' => $admin->id,
    ]);
    ExamQuestion::factory()->for($draftExam)->create();

    $this->actingAs($admin)
        ->get(route('admin.cbt.question-bank.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/cbt/overview')
            ->where('exams.data.0.can_edit', true)
            ->where('exams.data.0.can_delete', true)
        );

    $this->actingAs($admin)
        ->delete(route('admin.cbt.exams.destroy', $draftExam))
        ->assertRedirect();

    expect(Exam::query()->find($draftExam->id))->toBeNull();

    // Ujian yang sudah memiliki sesi peserta tidak bisa dihapus.
    $activeExam = Exam::factory()->for($subject)->create([
        'status' => ExamStatus::Running,
        'created_by' => $admin->id,
    ]);
    $student = Student::factory()->for($unit)->create();
    ExamSession::factory()->for($activeExam)->for($student)->create();

    $this->actingAs($admin)
        ->delete(route('admin.cbt.exams.destroy', $activeExam))
        ->assertStatus(422);

    expect(Exam::query()->find($activeExam->id))->not->toBeNull();
});

test('soal ujian dapat diekspor ke PDF dan Word docx', function (): void {
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $unit = Unit::factory()->create();
    $subject = Subject::factory()->for($unit)->create();
    $exam = Exam::factory()->for($subject)->create(['created_by' => $admin->id]);

    ExamQuestion::factory()->for($exam)->create([
        'type' => ExamQuestionType::Mcq,
        'body' => 'Soal pilihan ganda',
        'answer_key' => ['correct' => 'A'],
        'sort_order' => 1,
    ]);
    ExamQuestion::factory()->for($exam)->create([
        'type' => ExamQuestionType::Matching,
        'body' => 'Soal menjodohkan',
        'answer_key' => ['pairs' => ['A' => '1']],
        'sort_order' => 2,
    ]);
    ExamQuestion::factory()->for($exam)->create([
        'type' => ExamQuestionType::EssayPaper,
        'body' => 'Soal essay kertas',
        'answer_key' => null,
        'sort_order' => 3,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.cbt.questions.export.pdf', ['exam' => $exam->id, 'paper' => 'f4', 'orientation' => 'landscape', 'include_key' => 1]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($admin)
        ->get(route('admin.cbt.questions.export.word', ['exam' => $exam->id, 'paper' => 'f4', 'orientation' => 'landscape', 'include_key' => 1]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
});
