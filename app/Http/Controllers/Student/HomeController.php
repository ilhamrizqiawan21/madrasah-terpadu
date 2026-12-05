<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\ExamResultStatus;
use App\Enums\ExamStatus;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\LessonSchedule;
use App\Models\PpdbApplicant;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\User;
use App\Services\Behavior\StudentPointSummaryService;
use App\Services\Features\FeatureFlags;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\ReportGrades\RemedialReportService;
use App\Services\Students\StudentService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda siswa (ADR-047). Baca-saja: status pendaftaran PPDB sampai diterima, lalu data siswa,
 * jadwal hari ini, tugas terbaru, nilai ujian CBT, dan rapor terbit.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, FeatureFlags $features, PpdbPortalService $portal, RemedialReportService $remedialReports, StudentPointSummaryService $points): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $applicant = $portal->applicantForStudentUser($user);
        if ($portal->shouldShowPpdbPortal($applicant)) {
            assert($applicant instanceof PpdbApplicant);

            return Inertia::render('student/portal/home', [
                'applicant' => $portal->applicantHeader($applicant),
                'summary' => $portal->homeSummary($applicant, $portal->paidFormOrder($applicant)),
                'selection' => $portal->selectionBooking($applicant),
            ]);
        }

        $student = Student::query()->with('unit')->where('user_id', $user->id)->first();

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $enrollment = $student?->enrollments()
            ->with('classroom.homeroomTeacher:id,name')
            ->when($activeYearId !== null, fn ($q) => $q->orderByRaw('academic_year_id = ? desc', [$activeYearId]))
            ->latest('id')
            ->first();

        $classroom = $enrollment?->classroom;
        $today = CarbonImmutable::now(AppTimezone::name());

        $todaySchedule = ($student !== null && $classroom !== null && $features->enabled(Feature::LessonSchedule))
            ? LessonSchedule::query()
                ->with(['period', 'subject:id,name', 'teacher:id,name', 'room:id,name'])
                ->where('classroom_id', $classroom->id)
                ->where('weekday', $today->dayOfWeekIso)
                ->get()
                ->sortBy(fn (LessonSchedule $item): int => $item->period->sort_order)
                ->values()
                ->map(fn (LessonSchedule $item): array => [
                    'id' => $item->id,
                    'period' => $item->period->name,
                    'starts_at' => substr($item->period->starts_at, 0, 5),
                    'ends_at' => substr($item->period->ends_at, 0, 5),
                    'subject' => $item->subject->name,
                    'teacher' => $item->teacher->name,
                    'room' => $item->room?->name,
                ])
                ->all()
            : [];

        $assignments = ($student !== null && $classroom !== null && $features->enabled(Feature::Assignments))
            ? Assignment::query()
                ->with([
                    'subject:id,name',
                    'submissions' => fn ($q) => $q->where('student_id', $student->id),
                ])
                ->where('classroom_id', $classroom->id)
                ->where('due_at', '>=', $today)
                ->orderBy('due_at')
                ->orderBy('id')
                ->limit(5)
                ->get()
                ->map(function (Assignment $a): array {
                    $sub = $a->submissions->first();

                    return [
                        'id' => $a->id,
                        'title' => $a->title,
                        'subject' => $a->subject->name,
                        'due_at' => $a->due_at->toIso8601String(),
                        'submitted' => $sub?->submitted_at !== null,
                        'score' => $sub?->score,
                    ];
                })
                ->all()
            : [];

        $examResults = ($student !== null && $features->enabled(Feature::Cbt))
            ? ExamSession::query()
                ->with(['exam.subject:id,name', 'result'])
                ->where('student_id', $student->id)
                ->whereHas('exam', fn ($q) => $q->where('show_result_to_guardian', true))
                ->whereHas('result', fn ($q) => $q->where('status', ExamResultStatus::Final->value))
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (ExamSession $session): array => [
                    'id' => $session->id,
                    'title' => $session->exam->title,
                    'subject' => $session->exam->subject->name,
                    'score' => $session->result?->score,
                ])
                ->all()
            : [];

        $openExams = ($student !== null && $classroom !== null && $features->enabled(Feature::Cbt))
            ? Exam::query()
                ->with('subject:id,name')
                ->whereHas('subject', fn ($q) => $q->where('unit_id', $student->unit_id))
                ->whereIn('status', [ExamStatus::Scheduled, ExamStatus::Running])
                ->where('opens_at', '<=', $today)
                ->where('closes_at', '>=', $today)
                ->orderBy('closes_at')
                ->orderBy('id')
                ->get()
                ->filter(fn (Exam $exam): bool => $exam->allowsStudent($student->id, $classroom->id))
                ->take(3)
                ->map(fn (Exam $exam): array => [
                    'id' => $exam->id,
                    'title' => $exam->title,
                    'subject' => $exam->subject->name,
                    'closes_at' => $exam->closes_at->setTimezone(AppTimezone::name())->toIso8601String(),
                ])
                ->values()
                ->all()
            : [];

        $reportCards = ($student !== null && $features->enabled(Feature::ReportCards))
            ? ReportCard::query()
                ->with('academicYear:id,name')
                ->where('student_id', $student->id)
                ->whereNotNull('published_at')
                ->latest('published_at')
                ->limit(6)
                ->get()
                ->map(fn (ReportCard $card): array => [
                    'id' => $card->id,
                    'academic_year' => $card->academicYear->name,
                    'semester' => $card->semester,
                    'published_at' => $card->published_at?->toIso8601String(),
                ])
                ->all()
            : [];

        return Inertia::render('student/home', [
            'name' => $user->name,
            'student' => $student === null ? null : [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit' => $student->unit->name,
                'classroom' => $classroom?->name,
                'homeroom_teacher' => $classroom?->homeroomTeacher?->name,
            ],
            'applicant' => $applicant === null ? null : [
                'registration_number' => $applicant->registration_number,
                'wave' => $applicant->wave->name,
                'unit' => $applicant->unit->name,
                'form_fee' => $applicant->wave->form_fee,
                'paid' => $applicant->isPaid(),
                'decision' => PpdbApplicant::DECISIONS[$applicant->decision] ?? PpdbApplicant::DECISIONS['pending'],
                'converted' => $applicant->status === PpdbApplicant::CONVERTED,
            ],
            'todaySchedule' => $todaySchedule,
            'assignments' => $assignments,
            'openExams' => $openExams,
            'examResults' => $examResults,
            'reportCards' => $reportCards,
            'remedials' => ($student !== null && $features->enabled(Feature::ReportCards))
                ? $remedialReports->forStudent($student)
                : [],
            'points' => ($student !== null && $features->enabled(Feature::Behavior))
                ? $points->balances($student, AcademicYear::query()->where('is_active', true)->first())
                : null,
            'welcome' => $student !== null
                && $student->welcome_seen_at === null
                && $applicant?->status === PpdbApplicant::CONVERTED
                ? ['classroom' => $classroom?->name, 'converted_at' => $applicant->converted_at?->toIso8601String()]
                : null,
        ]);
    }

    public function dismissWelcome(Request $request, StudentService $students): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->where('user_id', $user->id)->firstOrFail();
        $students->markWelcomeSeen($student, $user);

        return back();
    }
}
