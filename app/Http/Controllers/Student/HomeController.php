<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\ExamResultStatus;
use App\Enums\Feature;
use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\ExamSession;
use App\Models\LessonSchedule;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\ReportGrades\RemedialReportService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda siswa (ADR-047). Baca-saja: status pendaftaran PPDB sampai diterima, lalu data siswa,
 * jadwal hari ini, tugas terbaru, nilai ujian CBT, dan rapor terbit.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, FeatureFlags $features, PpdbPortalService $portal, RemedialReportService $remedialReports): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $applicant = $portal->applicantForStudentUser($user);
        if ($portal->shouldShowPpdbPortal($applicant)) {
            assert($applicant instanceof PpdbApplicant);

            return Inertia::render('student/portal/home', [
                'applicant' => $portal->applicantHeader($applicant),
                'summary' => $portal->homeSummary($applicant, $portal->paidFormOrder($applicant)),
                'selection' => $this->selectionPayload($applicant),
            ]);
        }

        $student = Student::query()->with('unit')->where('user_id', $user->id)->first();

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $enrollment = $student?->enrollments()
            ->with('classroom')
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
                ->orderByDesc('due_at')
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
                'nis' => $student->nis,
                'unit' => $student->unit->name,
                'classroom' => $classroom?->name,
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
            'examResults' => $examResults,
            'reportCards' => $reportCards,
            'remedials' => ($student !== null && $features->enabled(Feature::ReportCards))
                ? $remedialReports->forStudent($student)
                : [],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function selectionPayload(PpdbApplicant $applicant): ?array
    {
        $applicant->loadMissing(['wave', 'selectionSession']);
        $wave = $applicant->wave;
        if ($wave->flow !== PpdbFlow::Staged) {
            return null;
        }

        $now = CarbonImmutable::now(AppTimezone::name());
        $deadline = $wave->selection_booking_deadline?->setTimezone(AppTimezone::name());
        $bookingOpen = $applicant->isPaid()
            && $applicant->disqualified_at === null
            && $applicant->status !== PpdbApplicant::CONVERTED
            && $applicant->decision === 'pending'
            && $applicant->selection_attendance === SelectionAttendance::Scheduled
            && ! $wave->isAnnounced()
            && $deadline !== null && $now->lt($deadline);

        $sessions = $wave->selectionSessions()
            ->withCount(['applicants as booked_count' => fn ($q) => $q->whereNull('disqualified_at')])
            ->where('is_active', true)
            ->get()
            ->map(static function (PpdbSelectionSession $s): array {
                $booked = (int) $s->getAttribute('booked_count');
                $cap = $s->capacity;

                return [
                    'id' => $s->id,
                    'starts_at' => $s->starts_at->setTimezone(AppTimezone::name())->toIso8601String(),
                    'ends_at' => $s->ends_at->setTimezone(AppTimezone::name())->toIso8601String(),
                    'capacity' => $cap,
                    'booked_count' => $booked,
                    'remaining' => $cap !== null ? max(0, $cap - $booked) : 0,
                    'bookable' => $cap !== null && $booked < $cap && $s->starts_at->isFuture(),
                ];
            })
            ->values()
            ->all();

        $current = $applicant->selectionSession;

        return [
            'flow' => $wave->flow->value,
            'booking_deadline' => $deadline?->toIso8601String(),
            'booking_open' => $bookingOpen,
            // Jadwal ditampilkan sampai hasil diumumkan; sesudahnya yang penting tahap berikutnya.
            'finished' => $wave->isAnnounced() || $applicant->selection_attendance !== SelectionAttendance::Scheduled,
            'form_paid' => $applicant->isPaid(),
            'disqualified_at' => $applicant->disqualified_at?->setTimezone(AppTimezone::name())->toIso8601String(),
            'disqualification_reason' => $applicant->disqualification_reason,
            'attendance' => $applicant->selection_attendance->value,
            'attendance_label' => $applicant->selection_attendance->label(),
            'current_session' => $current !== null ? [
                'id' => $current->id,
                'starts_at' => $current->starts_at->setTimezone(AppTimezone::name())->toIso8601String(),
                'ends_at' => $current->ends_at->setTimezone(AppTimezone::name())->toIso8601String(),
            ] : null,
            'available_sessions' => $sessions,
        ];
    }
}
