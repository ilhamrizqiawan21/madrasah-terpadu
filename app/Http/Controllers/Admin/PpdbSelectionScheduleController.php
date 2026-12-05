<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
use App\Http\Controllers\Controller;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbInterviewCalendar;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Support\AppTimezone;
use App\Support\SchoolContext;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PpdbSelectionScheduleController extends Controller
{
    public function __construct(private readonly PpdbSelectionSessionService $sessions) {}

    public function index(Request $request, PpdbInterviewCalendar $calendar): Response
    {
        $actor = $this->actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        $unitId = $boundUnitId ?? ($request->integer('unit_id') ?: Unit::query()
            ->where('code', SchoolContext::resolve($request->session())['unit'])->value('id'));
        // Tanpa pilihan, buka gelombang berjalan terdekat agar panitia langsung melihat pesertanya.
        $defaultWaveId = PpdbWave::query()->where('flow', PpdbFlow::Staged->value)
            ->when($unitId !== null, fn (Builder $query) => $query->where('unit_id', $unitId))
            ->whereNull('announced_at')->orderBy('closes_on')->orderBy('id')->value('id');
        $waveId = $request->integer('wave') ?: ($defaultWaveId !== null ? (int) $defaultWaveId : null);
        $sessionId = $request->integer('session') ?: null;

        $selectedWave = null;
        if ($waveId !== null) {
            $selectedWave = PpdbWave::query()->with(['unit:id,code', 'academicYear:id,starts_on'])->findOrFail($waveId);
            abort_unless(UnitScope::allows($actor, $selectedWave->unit_id), 403);
            abort_unless($selectedWave->flow === PpdbFlow::Staged, 404);
            if ($boundUnitId === null) {
                $unitId = $selectedWave->unit_id;
            }
        }

        $waves = PpdbWave::query()->where('flow', PpdbFlow::Staged->value)
            ->when($unitId !== null, fn (Builder $query) => $query->where('unit_id', $unitId))
            ->with('unit:id,code')
            ->orderByDesc('academic_year_id')->orderBy('name')->get();

        $sessions = $selectedWave === null
            ? collect()
            : $selectedWave->selectionSessions()->withCount([
                'applicants as booked_count' => fn (Builder $query) => $query->whereNull('disqualified_at'),
                'applicants as present_count' => fn (Builder $query) => $query->whereNull('disqualified_at')->where('selection_attendance', SelectionAttendance::Present->value),
                'applicants as absent_count' => fn (Builder $query) => $query->whereNull('disqualified_at')->where('selection_attendance', SelectionAttendance::Absent->value),
                'applicants as scheduled_count' => fn (Builder $query) => $query->whereNull('disqualified_at')->where('selection_attendance', SelectionAttendance::Scheduled->value),
            ])->orderBy('starts_at')->get();

        $selectedSession = null;
        if ($sessionId !== null) {
            $selectedSession = $sessions->firstWhere('id', $sessionId);
            abort_if($selectedSession === null, 404);
        } elseif ($sessions->isNotEmpty()) {
            $selectedSession = $sessions->first();
        }

        $canAssign = $selectedWave !== null && ! $selectedWave->isAnnounced() && ! $selectedWave->hasAcademicYearStarted();
        $unassigned = $selectedWave === null
            ? collect()
            : $selectedWave->applicants()
                ->where('status', PpdbApplicant::PAID)
                ->where('decision', 'pending')
                ->whereNull('selection_session_id')
                ->whereNull('disqualified_at')
                ->orderBy('registration_number')
                ->get(['id', 'unit_id', 'registration_number', 'name', 'fee_paid_at']);
        $earliestPayment = $unassigned->whereNotNull('fee_paid_at')->sortBy('fee_paid_at')->first()?->fee_paid_at;
        $holidays = $selectedWave !== null && $earliestPayment !== null
            ? $calendar->holidaysFrom($selectedWave->unit_id, $earliestPayment)
            : [];

        $now = CarbonImmutable::now(AppTimezone::name());
        $participants = $selectedSession === null
            ? collect()
            : PpdbApplicant::query()->where('ppdb_wave_id', $selectedWave->id)
                ->where('selection_session_id', $selectedSession->id)
                ->orderBy('registration_number')->get()
                ->map(function (PpdbApplicant $applicant) use ($selectedSession, $now, $canAssign): array {
                    $attendance = $applicant->selection_attendance;
                    $reason = null;
                    if ($applicant->disqualified_at !== null) {
                        $reason = 'Pendaftar sudah gugur.';
                    } elseif ($applicant->status === PpdbApplicant::CONVERTED) {
                        $reason = 'Pendaftar sudah menjadi siswa.';
                    } elseif ($applicant->decision !== 'pending') {
                        $reason = 'Keputusan seleksi sudah dicatat.';
                    } elseif ($selectedSession->starts_at->gt($now)) {
                        $reason = 'Tes belum dimulai.';
                    }

                    return [
                        'id' => $applicant->id,
                        'registration_number' => $applicant->registration_number,
                        'name' => $applicant->name,
                        'attendance' => $attendance->value,
                        'attendance_label' => $attendance->label(),
                        'can_record' => $reason === null,
                        'record_disabled_reason' => $reason,
                        'can_reschedule' => $canAssign && $applicant->disqualified_at === null
                            && $applicant->status === PpdbApplicant::PAID
                            && $applicant->decision === 'pending',
                    ];
                });

        $tz = AppTimezone::name();

        return Inertia::render('admin/ppdb/schedule', [
            'waves' => $waves->map(fn (PpdbWave $wave): array => [
                'value' => (string) $wave->id,
                'label' => $wave->unit->code.' · '.$wave->name,
            ])->values()->all(),
            'units' => UnitScope::unitOptions($actor, true),
            'filters' => ['unit_id' => $unitId, 'wave' => $selectedWave?->id, 'session' => $selectedSession?->id],
            'selectedWave' => $selectedWave === null ? null : [
                'id' => $selectedWave->id,
                'name' => $selectedWave->name,
                'unit' => $selectedWave->unit->code,
            ],
            'sessions' => $sessions->map(fn (PpdbSelectionSession $session): array => [
                'id' => $session->id,
                'starts_at' => $session->starts_at->setTimezone($tz)->toIso8601String(),
                'ends_at' => $session->ends_at->setTimezone($tz)->toIso8601String(),
                'capacity' => $session->capacity,
                'booked_count' => (int) $session->getAttribute('booked_count'),
                'present_count' => (int) $session->getAttribute('present_count'),
                'absent_count' => (int) $session->getAttribute('absent_count'),
                'scheduled_count' => (int) $session->getAttribute('scheduled_count'),
                'is_active' => $session->is_active,
            ])->values()->all(),
            'selectedSession' => $selectedSession === null ? null : [
                'id' => $selectedSession->id,
                'starts_at' => $selectedSession->starts_at->setTimezone($tz)->toIso8601String(),
                'ends_at' => $selectedSession->ends_at->setTimezone($tz)->toIso8601String(),
            ],
            'participants' => $participants->values()->all(),
            'canAssign' => $canAssign,
            'interviewHours' => Config::array('ppdb.interview.hours'),
            'unassigned' => $unassigned->map(fn (PpdbApplicant $applicant): array => [
                'id' => $applicant->id,
                'registration_number' => $applicant->registration_number,
                'name' => $applicant->name,
                'fee_paid_at' => $applicant->fee_paid_at?->setTimezone(PpdbInterviewCalendar::TIMEZONE)->toIso8601String(),
                'window_ends_on' => ($calendar->window($applicant, $holidays)[Config::integer('ppdb.interview.window_days') - 1] ?? null)?->toDateString(),
            ])->values()->all(),
        ]);
    }

    public function recordAttendance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'applicant_ids' => ['required', 'array', 'min:1', 'max:200'],
            'applicant_ids.*' => ['required', 'integer', 'distinct'],
            'attendance' => ['required', 'string', Rule::in([SelectionAttendance::Present->value, SelectionAttendance::Absent->value])],
        ]);

        $count = $this->sessions->recordAttendanceBulk(
            array_values(array_map('intval', $data['applicant_ids'])),
            SelectionAttendance::from((string) $data['attendance']),
            $this->actor($request),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Kehadiran {$count} pendaftar berhasil dicatat."]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
