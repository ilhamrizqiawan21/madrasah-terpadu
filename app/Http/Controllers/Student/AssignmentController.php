<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Services\Elearning\AssignmentSubmissionService;
use App\Services\Features\FeatureFlags;
use App\Support\AppTimezone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Daftar & pengumpulan Tugas & PR di portal siswa (foto/berkas jawaban).
 */
class AssignmentController extends Controller
{
    public function index(Request $request, FeatureFlags $features): Response
    {
        abort_unless($features->enabled(Feature::Assignments), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->with('unit')->where('user_id', $user->id)->first();
        abort_unless($student instanceof Student, 404);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $enrollment = $activeYearId !== null
            ? Enrollment::query()
                ->with('classroom:id,name')
                ->where('student_id', $student->id)
                ->where('academic_year_id', $activeYearId)
                ->first()
            : null;

        $assignments = $enrollment !== null
            ? Assignment::query()
                ->with([
                    'subject:id,name',
                    'teacher:id,name',
                    'submissions' => fn ($q) => $q->where('student_id', $student->id),
                ])
                ->where('classroom_id', $enrollment->classroom_id)
                ->orderByDesc('due_at')
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (Assignment $a): array => [
                    'id' => $a->id,
                    'subject_name' => $a->subject->name,
                    'teacher_name' => $a->teacher->name,
                    'title' => $a->title,
                    'description' => $a->description,
                    'due_at' => $a->due_at->setTimezone(AppTimezone::name())->toIso8601String(),
                    'has_attachment' => $a->attachment_path !== null,
                    'submission' => ($s = $a->submissions->first()) === null ? null : [
                        'submitted_at' => $s->submitted_at?->setTimezone(AppTimezone::name())->toIso8601String(),
                        'late' => $s->submitted_at !== null && $s->submitted_at->greaterThan($a->due_at),
                        'file_name' => $s->file_name,
                        'note' => $s->note,
                        'score' => $s->score,
                        'feedback' => $s->feedback,
                    ],
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('student/assignments', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit' => $student->unit->name,
                'classroom' => $enrollment?->classroom->name,
            ],
            'assignments' => $assignments,
        ]);
    }

    public function attachment(Request $request, Assignment $assignment, FeatureFlags $features): StreamedResponse
    {
        abort_unless($features->enabled(Feature::Assignments), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->where('user_id', $user->id)->first();
        abort_unless($student instanceof Student, 404);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $enrolled = $activeYearId !== null && Enrollment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $activeYearId)
            ->where('classroom_id', $assignment->classroom_id)
            ->exists();

        abort_unless($enrolled, 404);
        abort_if($assignment->attachment_path === null || ! Storage::disk('local')->exists($assignment->attachment_path), 404);

        return Storage::disk('local')->download($assignment->attachment_path);
    }

    public function submit(Request $request, Assignment $assignment, AssignmentSubmissionService $submissions, FeatureFlags $features): RedirectResponse
    {
        abort_unless($features->enabled(Feature::Assignments), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->where('user_id', $user->id)->first();
        abort_unless($student instanceof Student, 404);
        abort_unless($submissions->isEnrolled($assignment, $student), 404);

        $data = $request->validate([
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png,zip', 'max:10240'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [], ['file' => 'berkas jawaban', 'note' => 'jawaban singkat']);

        $submissions->submit($assignment, $student, $request->file('file'), $data['note'] ?? null, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jawaban tugas terkirim ke guru.']);

        return back();
    }
}
