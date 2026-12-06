<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbInterviewCalendar;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Support\AppTimezone;
use App\Support\SchoolContext;
use App\Support\TableExport;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class PpdbSelectionScheduleController extends Controller
{
    public function __construct(private readonly PpdbSelectionSessionService $sessions) {}

    public function index(Request $request, PpdbInterviewCalendar $calendar): Response|HttpResponse
    {
        $actor = $this->actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        $unitId = $boundUnitId ?? ($request->has('unit_id')
            ? ($request->integer('unit_id') ?: null)
            : Unit::query()->where('code', SchoolContext::resolve($request->session())['unit'])->value('id'));
        // Tanpa pilihan, buka gelombang berjalan terdekat agar panitia langsung melihat pesertanya.
        $defaultWaveId = PpdbWave::query()->where('flow', PpdbFlow::Staged->value)
            ->when($unitId !== null, fn (Builder $query) => $query->where('unit_id', $unitId))
            ->whereNull('announced_at')->orderBy('closes_on')->orderBy('id')->value('id');
        $waveId = $request->has('wave')
            ? ($request->integer('wave') ?: null)
            : ($defaultWaveId !== null ? (int) $defaultWaveId : null);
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
        $q = trim($request->string('q')->toString());
        $dateFrom = $this->validDate($request->string('date_from')->toString());
        $dateTo = $this->validDate($request->string('date_to')->toString());
        $attendance = $request->string('attendance')->toString();
        if (! in_array($attendance, array_map(static fn (SelectionAttendance $value): string => $value->value, SelectionAttendance::cases()), true)) {
            $attendance = '';
        }
        $tab = $request->string('tab')->toString() === 'unassigned' ? 'unassigned' : 'scheduled';
        $waveIds = $selectedWave === null
            ? array_values(array_map('intval', $waves->modelKeys()))
            : [$selectedWave->id];

        $relations = ['selectionSession', 'wave.unit:id,code', 'wave.academicYear:id,starts_on'];
        $applySearch = static function (Builder $query) use ($q): void {
            $query->when($q !== '', fn (Builder $search) => $search->where(fn (Builder $nested) => $nested
                ->where('ppdb_applicants.name', 'like', "%{$q}%")
                ->orWhere('ppdb_applicants.registration_number', 'like', "%{$q}%")));
        };

        $scheduledQuery = PpdbApplicant::query()->with($relations)
            ->join('ppdb_selection_sessions as selection_sessions', 'selection_sessions.id', '=', 'ppdb_applicants.selection_session_id')
            ->select('ppdb_applicants.*')
            ->whereIn('ppdb_applicants.ppdb_wave_id', $waveIds)
            ->whereNotNull('ppdb_applicants.selection_session_id')
            ->when($sessionId !== null, fn (Builder $query) => $query->where('ppdb_applicants.selection_session_id', $sessionId))
            ->when($attendance !== '', fn (Builder $query) => $query->where('ppdb_applicants.selection_attendance', $attendance));
        $applySearch($scheduledQuery);
        if ($dateFrom !== null && $dateTo !== null) {
            $scheduledQuery->whereBetween('selection_sessions.starts_at', ["{$dateFrom} 00:00:00", "{$dateTo} 23:59:59"]);
        } elseif ($dateFrom !== null) {
            $scheduledQuery->whereDate('selection_sessions.starts_at', $dateFrom);
        } elseif ($dateTo !== null) {
            $scheduledQuery->whereDate('selection_sessions.starts_at', '<=', $dateTo);
        }

        $unassignedQuery = PpdbApplicant::query()->with($relations)
            ->whereIn('ppdb_applicants.ppdb_wave_id', $waveIds)
            ->where('status', PpdbApplicant::PAID)
            ->where('decision', 'pending')
            ->whereNull('selection_session_id')
            ->whereNull('disqualified_at');
        $applySearch($unassignedQuery);

        $tz = AppTimezone::name();
        $now = CarbonImmutable::now($tz);
        $mapScheduled = static function (PpdbApplicant $applicant) use ($now, $tz): array {
            $session = $applicant->selectionSession;
            $wave = $applicant->wave;
            $attendance = $applicant->selection_attendance;
            $reason = null;
            if ($applicant->disqualified_at !== null) {
                $reason = 'Pendaftar sudah gugur.';
            } elseif ($applicant->status === PpdbApplicant::CONVERTED) {
                $reason = 'Pendaftar sudah menjadi siswa.';
            } elseif ($applicant->decision !== 'pending') {
                $reason = 'Keputusan seleksi sudah dicatat.';
            } elseif ($session->starts_at->gt($now)) {
                $reason = 'Tes belum dimulai.';
            }

            return [
                'id' => $applicant->id,
                'registration_number' => $applicant->registration_number,
                'name' => $applicant->name,
                'gender' => $applicant->gender,
                'wave_id' => $wave->id,
                'wave' => $wave->unit->code.' · '.$wave->name,
                'starts_at' => $session->starts_at->setTimezone($tz)->toIso8601String(),
                'ends_at' => $session->ends_at->setTimezone($tz)->toIso8601String(),
                'attendance' => $attendance->value,
                'attendance_label' => $attendance->label(),
                'can_record' => $reason === null,
                'record_disabled_reason' => $reason,
                'can_reschedule' => ! $applicant->isResultAnnounced() && $applicant->disqualified_at === null
                    && $applicant->status === PpdbApplicant::PAID
                    && $applicant->decision === 'pending',
                'can_place' => false,
            ];
        };
        $previewUnassigned = (clone $unassignedQuery)->orderBy('registration_number')->limit(25)->get();
        $visibleQuery = $tab === 'unassigned'
            ? (clone $unassignedQuery)->orderBy('registration_number')
            : $scheduledQuery->orderBy('selection_sessions.starts_at')->orderBy('ppdb_applicants.registration_number');
        $page = $visibleQuery->paginate(25)->withQueryString();
        $pageRows = $page->getCollection()->map(function (PpdbApplicant $applicant) use ($tab, $mapScheduled, $calendar, $tz): array {
            if ($tab === 'scheduled') {
                return $mapScheduled($applicant);
            }

            $wave = $applicant->wave;
            $holidays = $calendar->holidaysFrom($applicant->unit_id, $applicant->fee_paid_at ?? CarbonImmutable::now($tz));

            return [
                'id' => $applicant->id,
                'registration_number' => $applicant->registration_number,
                'name' => $applicant->name,
                'gender' => $applicant->gender,
                'wave_id' => $wave->id,
                'wave' => $wave->unit->code.' · '.$wave->name,
                'starts_at' => null,
                'ends_at' => null,
                'attendance' => null,
                'attendance_label' => 'Belum terjadwal',
                'can_record' => false,
                'record_disabled_reason' => null,
                'can_reschedule' => false,
                'can_place' => ! $applicant->isResultAnnounced() && ! $wave->hasAcademicYearStarted(),
                'fee_paid_at' => $applicant->fee_paid_at?->setTimezone($tz)->toIso8601String(),
                'window_ends_on' => $this->windowEnd($calendar, $applicant, $holidays),
            ];
        })->values()->all();

        $legacyUnassigned = $previewUnassigned->map(function (PpdbApplicant $applicant) use ($calendar, $tz): array {
            $wave = $applicant->wave;
            $holidays = $calendar->holidaysFrom($applicant->unit_id, $applicant->fee_paid_at ?? CarbonImmutable::now($tz));

            return [
                'id' => $applicant->id,
                'registration_number' => $applicant->registration_number,
                'name' => $applicant->name,
                'fee_paid_at' => $applicant->fee_paid_at?->setTimezone($tz)->toIso8601String(),
                'window_ends_on' => $this->windowEnd($calendar, $applicant, $holidays),
                'can_place' => ! $applicant->isResultAnnounced() && ! $wave->hasAcademicYearStarted(),
            ];
        })->values()->all();

        $export = TableExport::respond(
            $request,
            'Jadwal Seleksi PPDB',
            $selectedWave === null ? 'Semua gelombang' : $selectedWave->name,
            ['No', 'Tanggal', 'Jam WITA', 'No. daftar', 'Nama', 'L/P', 'Gelombang', 'Kehadiran'],
            function () use ($tab, $scheduledQuery, $unassignedQuery, $mapScheduled, $calendar, $tz): array {
                $rows = $tab === 'scheduled'
                    ? $scheduledQuery->orderBy('selection_sessions.starts_at')->orderBy('ppdb_applicants.registration_number')->get()->map($mapScheduled)
                    : $unassignedQuery->orderBy('registration_number')->get()->map(function (PpdbApplicant $applicant) use ($calendar, $tz): array {
                        $wave = $applicant->wave;
                        $holidays = $calendar->holidaysFrom($applicant->unit_id, $applicant->fee_paid_at ?? CarbonImmutable::now($tz));

                        return [
                            'id' => $applicant->id,
                            'registration_number' => $applicant->registration_number,
                            'name' => $applicant->name,
                            'gender' => $applicant->gender,
                            'wave' => $wave->unit->code.' · '.$wave->name,
                            'starts_at' => null,
                            'ends_at' => null,
                            'attendance_label' => 'Belum terjadwal',
                            'window_ends_on' => $this->windowEnd($calendar, $applicant, $holidays),
                        ];
                    });

                return TableExport::numbered($rows->map(fn (array $row): array => [
                    $row['starts_at'] === null ? null : CarbonImmutable::parse($row['starts_at'])->translatedFormat('l, j F Y'),
                    $row['starts_at'] === null ? '' : CarbonImmutable::parse($row['starts_at'])->format('H.i').'–'.CarbonImmutable::parse($row['ends_at'])->format('H.i'),
                    $row['registration_number'], $row['name'], $row['gender'], $row['wave'], $row['attendance_label'],
                ]));
            },
            'portrait',
        );
        if ($export !== null) {
            return $export;
        }

        return Inertia::render('admin/ppdb/schedule', [
            'canManage' => $actor->can(Permission::StudentsManage->value),
            'waves' => $waves->map(fn (PpdbWave $wave): array => [
                'value' => (string) $wave->id,
                'label' => $wave->unit->code.' · '.$wave->name,
            ])->values()->all(),
            'units' => UnitScope::unitOptions($actor, true),
            'filters' => [
                'unit_id' => $boundUnitId === null && $request->has('unit_id') && $unitId === null ? 0 : $unitId,
                'wave' => $request->has('wave') && $selectedWave === null ? 0 : $selectedWave?->id,
                'session' => $selectedSession?->id,
                'q' => $q, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'attendance' => $attendance, 'tab' => $tab,
            ],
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
            'participants' => $pageRows,
            'pagination' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            ],
            'canAssign' => $canAssign,
            'interviewHours' => $selectedWave?->interviewSettings()['hours'] ?? [],
            'unassigned' => $legacyUnassigned,
        ]);
    }

    /**
     * Dashboard PPDB (ADR-058): ringkasan satu tahun ajaran untuk semua gelombang dan unit dalam
     * cakupan pengguna. Unit dan gelombang hanya saringan opsional.
     */
    public function dashboard(Request $request): Response|HttpResponse
    {
        $actor = $this->actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        $unitId = $boundUnitId ?? ($request->integer('unit_id') ?: null);
        $scoped = PpdbWave::query()
            ->when($unitId !== null, fn (Builder $query) => $query->where('unit_id', $unitId));

        $years = AcademicYear::query()->whereIn('id', (clone $scoped)->select('academic_year_id'))
            ->orderByDesc('starts_on')->get(['id', 'name', 'starts_on']);
        // Tanpa pilihan: tahun ajaran gelombang yang masih berjalan, selain itu yang terbaru.
        $defaultYearId = (clone $scoped)->whereNull('announced_at')
            ->whereHas('academicYear', fn (Builder $query) => $query->where('starts_on', '>', CarbonImmutable::now(AppTimezone::name())->toDateString()))
            ->orderBy('closes_on')->value('academic_year_id') ?? $years->first()?->id;
        $yearId = $request->integer('year') ?: $defaultYearId;
        $year = $years->firstWhere('id', $yearId);
        abort_if($yearId !== null && $year === null, 404);

        $waves = $year === null ? collect() : (clone $scoped)->where('academic_year_id', $year->id)
            ->with(['unit:id,code', 'academicYear:id,starts_on'])->orderBy('unit_id')->orderBy('name')->get();
        $waveId = $request->integer('wave') ?: null;
        $selected = $waveId === null ? $waves : $waves->where('id', $waveId)->values();
        abort_if($waveId !== null && $selected->isEmpty(), 404);
        $waveIds = array_values($selected->map(fn (PpdbWave $wave): int => $wave->id)->all());
        $staged = $selected->filter(fn (PpdbWave $wave): bool => $wave->flow === PpdbFlow::Staged);
        $label = fn (PpdbWave $wave): string => $wave->unit->code.' · '.$wave->name;

        $export = TableExport::respond(
            $request,
            'Jadwal Wawancara PPDB',
            'Tahun ajaran '.($year->name ?? '—').($waveId !== null ? ' · '.$label($selected->first()) : ''),
            ['No', 'Tanggal', 'Jam (WITA)', 'No. daftar', 'Nama', 'L/P', 'Gelombang', 'Kehadiran'],
            fn (): array => TableExport::numbered($this->participantsQuery($waveIds)
                ->join('ppdb_selection_sessions as s', 's.id', '=', 'ppdb_applicants.selection_session_id')
                ->orderBy('s.starts_at')->orderBy('ppdb_applicants.registration_number')
                ->select('ppdb_applicants.*')->with(['selectionSession', 'wave.unit:id,code'])->get()
                ->map(fn (PpdbApplicant $a): array => [
                    $a->selectionSession?->starts_at->setTimezone(PpdbInterviewCalendar::TIMEZONE)->translatedFormat('l, j F Y'),
                    $a->selectionSession === null ? '' : $a->selectionSession->starts_at->setTimezone(PpdbInterviewCalendar::TIMEZONE)->format('H.i')
                        .'–'.$a->selectionSession->ends_at->setTimezone(PpdbInterviewCalendar::TIMEZONE)->format('H.i'),
                    $a->registration_number, $a->name, $a->gender, $label($a->wave), $a->selection_attendance->label(),
                ])),
            'portrait',
        );
        if ($export !== null) {
            return $export;
        }

        $sessions = PpdbSelectionSession::query()->whereIn('ppdb_wave_id', $waveIds)->withCount([
            'applicants as booked_count' => fn (Builder $query) => $query->whereNull('disqualified_at'),
        ])->orderBy('starts_at')->get();

        $tz = PpdbInterviewCalendar::TIMEZONE;
        $today = CarbonImmutable::now($tz)->toDateString();
        $localDate = fn (PpdbSelectionSession $session): string => $session->starts_at->setTimezone($tz)->toDateString();
        $date = $request->string('date')->toString();
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $nearest = $sessions->first(fn (PpdbSelectionSession $session): bool => $localDate($session) >= $today) ?? $sessions->last();
            // Tanpa jadwal sama sekali: hari kerja terdekat, agar strip Senin–Jumat memuat tanggal terpilih.
            $day = CarbonImmutable::now($tz);
            $date = $nearest === null
                ? ($day->isWeekend() ? $day->next(CarbonImmutable::MONDAY) : $day)->toDateString()
                : $localDate($nearest);
        }

        $now = CarbonImmutable::now(AppTimezone::name());
        $wavesById = $selected->keyBy('id');
        $daySessionIds = $sessions->filter(fn (PpdbSelectionSession $session): bool => $localDate($session) === $date)->pluck('id');
        $participants = $daySessionIds->isEmpty() ? collect() : PpdbApplicant::query()
            ->whereIn('ppdb_wave_id', $waveIds)->whereIn('selection_session_id', $daySessionIds)->get()
            ->map(function (PpdbApplicant $applicant) use ($sessions, $wavesById, $label, $tz): array {
                /** @var PpdbSelectionSession $session */
                $session = $sessions->firstWhere('id', $applicant->selection_session_id);
                /** @var PpdbWave $wave */
                $wave = $wavesById->get($applicant->ppdb_wave_id);

                return [
                    'id' => $applicant->id,
                    'registration_number' => $applicant->registration_number,
                    'name' => $applicant->name,
                    'gender' => $applicant->gender,
                    'wave_id' => $wave->id,
                    'wave' => $label($wave),
                    'starts_at' => $session->starts_at->setTimezone($tz)->toIso8601String(),
                    'ends_at' => $session->ends_at->setTimezone($tz)->toIso8601String(),
                    'attendance' => $applicant->selection_attendance->value,
                    'attendance_label' => $applicant->selection_attendance->label(),
                    'disqualified' => $applicant->disqualified_at !== null,
                    'can_reschedule' => ! $applicant->setRelation('wave', $wave)->isResultAnnounced()
                        && ! $wave->hasAcademicYearStarted()
                        && $applicant->disqualified_at === null
                        && $applicant->status === PpdbApplicant::PAID
                        && $applicant->decision === 'pending',
                ];
            })->sortBy([['starts_at', 'asc'], ['registration_number', 'asc']]);

        return Inertia::render('admin/ppdb/dashboard', [
            'canManage' => $actor->can(Permission::StudentsManage->value),
            'years' => $years->map(fn (AcademicYear $y): array => ['value' => (string) $y->id, 'label' => $y->name])->values()->all(),
            'waves' => $waves->map(fn (PpdbWave $wave): array => ['value' => (string) $wave->id, 'label' => $label($wave)])->values()->all(),
            'units' => UnitScope::unitOptions($actor, true),
            'filters' => ['year' => $year?->id, 'unit_id' => $unitId, 'wave' => $waveId, 'date' => $date],
            'yearName' => $year?->name,
            'stats' => $this->stats($waveIds, array_values($staged->map(fn (PpdbWave $wave): int => $wave->id)->all())),
            'today' => $today,
            'sessions' => $sessions->map(fn (PpdbSelectionSession $session): array => [
                'starts_at' => $session->starts_at->setTimezone($tz)->toIso8601String(),
                'ends_at' => $session->ends_at->setTimezone($tz)->toIso8601String(),
                'capacity' => $session->capacity,
                'booked_count' => (int) $session->getAttribute('booked_count'),
            ])->values()->all(),
            'participants' => $participants->values()->all(),
            // Pengaturan wawancara per gelombang bertahap yang belum diumumkan (masih menjadwalkan).
            'interviewWaves' => $staged->reject(fn (PpdbWave $wave): bool => $wave->isAnnounced())
                ->map(fn (PpdbWave $wave): array => [
                    'id' => $wave->id,
                    'label' => $label($wave),
                    'settings' => $wave->interviewSettings(),
                ])->values()->all(),
            // Bawaan `config/ppdb.php`: kerangka kuota per jam tetap tampil sebelum ada gelombang.
            'defaultInterview' => (new PpdbWave)->interviewSettings(),
        ]);
    }

    /** @param  array<string, true>  $holidays */
    private function windowEnd(PpdbInterviewCalendar $calendar, PpdbApplicant $applicant, array $holidays): ?string
    {
        $window = $calendar->window($applicant, $holidays);

        return $window === [] ? null : $window[array_key_last($window)]->toDateString();
    }

    private function validDate(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  list<int>  $waveIds
     * @return Builder<PpdbApplicant>
     */
    private function participantsQuery(array $waveIds): Builder
    {
        return PpdbApplicant::query()->whereIn('ppdb_applicants.ppdb_wave_id', $waveIds)
            ->whereNotNull('ppdb_applicants.selection_session_id')
            ->whereNull('ppdb_applicants.disqualified_at');
    }

    /**
     * @param  list<int>  $waveIds
     * @param  list<int>  $stagedWaveIds
     * @return array{total: int, passed: int, booked: int, unassigned: int, interviewed: int}
     */
    private function stats(array $waveIds, array $stagedWaveIds): array
    {
        $row = PpdbApplicant::query()->whereIn('ppdb_wave_id', $waveIds)->toBase()->selectRaw(
            'count(*) as total,'
            .' sum(case when decision = ? then 1 else 0 end) as passed,'
            .' sum(case when selection_session_id is not null and disqualified_at is null then 1 else 0 end) as booked,'
            .' sum(case when selection_attendance = ? and disqualified_at is null then 1 else 0 end) as interviewed',
            ['passed', SelectionAttendance::Present->value],
        )->first();
        // Belum memilih hanya berlaku di alur bertahap: formulir lunas, belum dinilai, tanpa jadwal.
        $unassigned = PpdbApplicant::query()->whereIn('ppdb_wave_id', $stagedWaveIds)
            ->where('status', PpdbApplicant::PAID)->where('decision', 'pending')
            ->whereNull('selection_session_id')->whereNull('disqualified_at')->count();

        return [
            'total' => (int) ($row->total ?? 0),
            'passed' => (int) ($row->passed ?? 0),
            'booked' => (int) ($row->booked ?? 0),
            'unassigned' => $unassigned,
            'interviewed' => (int) ($row->interviewed ?? 0),
        ];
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
