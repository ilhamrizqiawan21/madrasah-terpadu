<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\BookLoan;
use App\Models\Classroom;
use App\Models\DormitoryRoom;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\LeaveRequest;
use App\Models\ReportCard;
use App\Models\StaffAttendance;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Users\StaffUserService;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Laporan operasional non-keuangan: Leger Nilai, Rekap Absensi Pegawai,
 * Izin & Sakit Siswa, Hunian Asrama, dan Perpustakaan.
 */
class OperationalReportController extends Controller
{
    public function ledger(Request $request): Response|SymfonyResponse
    {
        $unitId = $request->integer('unit_id') ?: null;
        $classroomId = $request->integer('classroom_id') ?: null;
        $semester = $request->string('semester')->toString() ?: '1';
        $activeYear = AcademicYear::query()->where('is_active', true)->first();

        $units = $this->activeUnits();
        $classrooms = Classroom::query()
            ->when($activeYear !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYear->id))
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name'])
            ->map(fn (Classroom $c): array => ['id' => $c->id, 'unit_id' => $c->unit_id, 'name' => $c->name])
            ->values()
            ->all();

        $subjects = Subject::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')
            ->limit(12)
            ->get(['id', 'code', 'name'])
            ->map(fn (Subject $s): array => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name])
            ->values()
            ->all();

        $enrollments = $activeYear !== null
            ? Enrollment::query()
                ->with(['student:id,unit_id,nis,name', 'classroom:id,name'])
                ->where('academic_year_id', $activeYear->id)
                ->when($classroomId !== null, fn (Builder $q) => $q->where('classroom_id', $classroomId))
                ->when($unitId !== null, fn (Builder $q) => $q->whereHas('student', fn (Builder $sq) => $sq->where('unit_id', $unitId)))
                ->limit(100)
                ->get()
            : collect();

        $studentIds = $enrollments->pluck('student_id')->all();

        $sessions = $studentIds !== []
            ? ExamSession::query()
                ->with(['exam:id,subject_id', 'result:id,exam_session_id,score'])
                ->whereIn('student_id', $studentIds)
                ->whereHas('result', fn (Builder $q) => $q->whereNotNull('score'))
                ->get()
            : collect();

        $reportCards = ($activeYear !== null && $studentIds !== [])
            ? ReportCard::query()
                ->where('academic_year_id', $activeYear->id)
                ->where('semester', $semester)
                ->whereIn('student_id', $studentIds)
                ->get()
                ->keyBy('student_id')
            : collect();

        $scoresByStudentSubject = [];
        foreach ($sessions as $session) {
            $score = $session->result?->score;
            if ($score === null) {
                continue;
            }
            $scoresByStudentSubject[$session->student_id][$session->exam->subject_id][] = $score;
        }

        $rows = [];
        foreach ($enrollments->sortBy(fn (Enrollment $e): string => $e->student->name) as $enrollment) {
            $sid = $enrollment->student_id;
            $subjectScores = [];
            $allScores = [];

            foreach ($subjects as $sub) {
                $list = $scoresByStudentSubject[$sid][$sub['id']] ?? [];
                $avg = $list !== [] ? (int) round(array_sum($list) / count($list)) : null;
                $subjectScores[$sub['id']] = $avg;
                if ($avg !== null) {
                    $allScores[] = $avg;
                }
            }

            $overallAvg = $allScores !== [] ? round(array_sum($allScores) / count($allScores), 1) : null;
            $card = $reportCards->get($sid);

            $rows[] = [
                'student_id' => $sid,
                'nis' => $enrollment->student->nis,
                'name' => $enrollment->student->name,
                'classroom_name' => $enrollment->classroom->name,
                'scores' => $subjectScores,
                'average' => $overallAvg,
                'rapor_published' => $card?->published_at !== null,
            ];
        }

        $export = TableExport::respond(
            $request,
            'Leger Nilai',
            'Tahun ajaran '.($activeYear->name ?? '-').' · Semester '.$semester.($classroomId !== null ? ' · Rombel '.(collect($classrooms)->firstWhere('id', $classroomId)['name'] ?? '') : ''),
            ['No', 'NIS', 'Nama siswa', 'Rombel', ...array_map(fn (array $s): string => (string) ($s['code'] ?: $s['name']), $subjects), 'Rata-rata', 'Rapor'],
            fn (): array => TableExport::numbered(array_map(fn (array $r): array => [
                $r['nis'], $r['name'], $r['classroom_name'],
                ...array_map(fn (array $s) => $r['scores'][$s['id']] ?? null, $subjects),
                $r['average'], $r['rapor_published'] ? 'Terbit' : 'Belum',
            ], $rows)),
        );
        if ($export !== null) {
            return $export;
        }

        return Inertia::render('admin/reports/ledger', [
            'rows' => $rows,
            'subjects' => $subjects,
            'units' => $units,
            'classrooms' => $classrooms,
            'activeYearName' => $activeYear->name ?? '—',
            'filters' => [
                'unit_id' => $unitId,
                'classroom_id' => $classroomId,
                'semester' => $semester,
            ],
        ]);
    }

    public function staffAttendance(Request $request): Response|SymfonyResponse
    {
        $tz = AppTimezone::name();
        $today = CarbonImmutable::now($tz);
        $dateFrom = $request->string('date_from')->toString() ?: $today->startOfMonth()->toDateString();
        $dateTo = $request->string('date_to')->toString() ?: $today->toDateString();
        $search = trim($request->string('search')->toString());

        $staffUsers = User::query()
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('name', StaffUserService::staffRoleValues()))
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        $records = StaffAttendance::query()
            ->whereDate('work_date', '>=', $dateFrom)
            ->whereDate('work_date', '<=', $dateTo)
            ->get(['user_id', 'status', 'verified_at']);

        $grouped = [];
        $unverifiedByUser = [];
        foreach ($records as $r) {
            $grouped[$r->user_id][$r->status] = ($grouped[$r->user_id][$r->status] ?? 0) + 1;
            if ($r->verified_at === null) {
                $unverifiedByUser[$r->user_id] = ($unverifiedByUser[$r->user_id] ?? 0) + 1;
            }
        }

        $totals = ['present' => 0, 'late' => 0, 'leave' => 0, 'sick' => 0, 'absent' => 0, 'unverified' => 0];
        $rows = [];

        foreach ($staffUsers as $u) {
            $counts = $grouped[$u->id] ?? [];
            $present = $counts['present'] ?? 0;
            $late = $counts['late'] ?? 0;
            $leave = $counts['leave'] ?? 0;
            $sick = $counts['sick'] ?? 0;
            $absent = $counts['absent'] ?? 0;
            $unverified = $unverifiedByUser[$u->id] ?? 0;

            $totals['present'] += $present;
            $totals['late'] += $late;
            $totals['leave'] += $leave;
            $totals['sick'] += $sick;
            $totals['absent'] += $absent;
            $totals['unverified'] += $unverified;

            $rows[] = [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'present' => $present,
                'late' => $late,
                'leave' => $leave,
                'sick' => $sick,
                'absent' => $absent,
                'unverified' => $unverified,
                'total' => $present + $late + $leave + $sick + $absent,
            ];
        }

        $totalAll = $totals['present'] + $totals['late'] + $totals['leave'] + $totals['sick'] + $totals['absent'];
        $export = TableExport::respond(
            $request,
            'Rekap Absensi Pegawai',
            'Periode '.CarbonImmutable::parse($dateFrom)->format('d/m/Y').' – '.CarbonImmutable::parse($dateTo)->format('d/m/Y'),
            ['No', 'Nama pegawai', 'Username', 'Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpa', 'Belum dicek', 'Total'],
            fn (): array => TableExport::numbered(array_map(fn (array $r): array => [
                $r['name'],
                $r['username'],
                $r['present'],
                $r['late'],
                $r['leave'],
                $r['sick'],
                $r['absent'],
                $r['unverified'] > 0 ? "{$r['unverified']} belum dicek" : '0',
                $r['total'],
            ], $rows)),
            'portrait',
            summary: $totals['unverified'] > 0
                ? ['Belum dicek' => "{$totals['unverified']} catatan gerbang belum dicek (belum masuk hitungan potongan gaji)."]
                : [],
            footer: fn (): array => [
                '',
                'Jumlah',
                '',
                $totals['present'],
                $totals['late'],
                $totals['leave'],
                $totals['sick'],
                $totals['absent'],
                $totals['unverified'] > 0 ? "{$totals['unverified']} belum dicek" : '0',
                $totalAll,
            ],
        );
        if ($export !== null) {
            return $export;
        }

        return Inertia::render('admin/reports/staff-attendance', [
            'rows' => $rows,
            'totals' => $totals,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'search' => $search,
            ],
        ]);
    }

    public function studentLeaves(Request $request): Response|SymfonyResponse
    {
        $tz = AppTimezone::name();
        $today = CarbonImmutable::now($tz);
        $unitId = $request->integer('unit_id') ?: null;
        $type = $request->string('type')->toString();
        $status = $request->string('status')->toString();
        $dateFrom = $request->string('date_from')->toString() ?: $today->startOfMonth()->toDateString();
        $dateTo = $request->string('date_to')->toString() ?: $today->toDateString();

        $baseQuery = LeaveRequest::query()
            ->with(['student:id,unit_id,nis,name', 'student.unit:id,code'])
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('student', fn (Builder $sq) => $sq->where('unit_id', $unitId)))
            ->when(in_array($type, ['excused', 'sick'], true), fn (Builder $q) => $q->where('type', $type))
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn (Builder $q) => $q->where('status', $status))
            ->whereDate('starts_on', '>=', $dateFrom)
            ->whereDate('starts_on', '<=', $dateTo);

        $allForSummary = (clone $baseQuery)->get(['student_id', 'type', 'status']);
        $summary = [
            'total' => $allForSummary->count(),
            'sick' => $allForSummary->filter(fn (LeaveRequest $l): bool => $l->type->value === 'sick')->count(),
            'leave' => $allForSummary->filter(fn (LeaveRequest $l): bool => $l->type->value === 'excused')->count(),
            'approved' => $allForSummary->filter(fn (LeaveRequest $l): bool => $l->status->value === 'approved')->count(),
        ];

        $export = TableExport::respond(
            $request,
            'Rekap Izin & Sakit Siswa',
            'Periode '.CarbonImmutable::parse($dateFrom)->format('d/m/Y').' – '.CarbonImmutable::parse($dateTo)->format('d/m/Y'),
            ['No', 'Unit', 'NIS', 'Nama siswa', 'Jenis', 'Mulai', 'Sampai', 'Alasan', 'Status'],
            fn (): array => TableExport::numbered((clone $baseQuery)->orderBy('starts_on')->orderBy('id')->get()->map(fn (LeaveRequest $l): array => [
                $l->student->unit->code, $l->student->nis, $l->student->name, $l->type->label(),
                $l->starts_on->format('d/m/Y'), $l->ends_on->format('d/m/Y'), $l->reason, $l->status->label(),
            ])),
            summary: ['Total pengajuan' => (string) $summary['total'], 'Sakit' => (string) $summary['sick'], 'Izin' => (string) $summary['leave'], 'Disetujui' => (string) $summary['approved']],
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = $baseQuery
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (LeaveRequest $l): array => [
            'id' => $l->id,
            'unit' => $l->student->unit->code,
            'student_name' => $l->student->name,
            'student_nis' => $l->student->nis,
            'type' => $l->type->value,
            'type_label' => $l->type->label(),
            'starts_on' => $l->starts_on->toDateString(),
            'ends_on' => $l->ends_on->toDateString(),
            'reason' => $l->reason,
            'status' => $l->status->value,
            'status_label' => $l->status->label(),
        ], $paginator->items()));

        return Inertia::render('admin/reports/student-leaves', [
            'leaves' => [
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'summary' => $summary,
            'units' => $this->activeUnits(),
            'filters' => [
                'unit_id' => $unitId,
                'type' => $type,
                'status' => $status,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    public function dormitory(Request $request): Response|SymfonyResponse
    {
        $unitId = $request->integer('unit_id') ?: null;
        $gender = $request->string('gender')->toString();

        $rooms = DormitoryRoom::query()
            ->with('unit:id,code')
            ->withCount('activePlacements')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(in_array($gender, ['L', 'P'], true), fn (Builder $q) => $q->where('gender', $gender))
            ->orderBy('building')
            ->orderBy('name')
            ->get();

        $totalCapacity = 0;
        $totalOccupied = 0;

        $rows = $rooms->map(function (DormitoryRoom $r) use (&$totalCapacity, &$totalOccupied): array {
            $occupied = (int) $r->active_placements_count;
            $totalCapacity += $r->capacity;
            $totalOccupied += $occupied;

            return [
                'id' => $r->id,
                'unit' => $r->unit->code,
                'building' => $r->building ?? '—',
                'name' => $r->name,
                'gender_label' => $r->gender->label(),
                'capacity' => $r->capacity,
                'occupied' => $occupied,
                'available' => max(0, $r->capacity - $occupied),
                'is_active' => $r->is_active,
            ];
        })->values()->all();

        $export = TableExport::respond(
            $request,
            'Laporan Hunian Asrama',
            'Per '.now('Asia/Makassar')->translatedFormat('j F Y'),
            ['No', 'Unit', 'Gedung', 'Kamar', 'Jenis', 'Kapasitas', 'Terisi', 'Sisa', 'Status'],
            fn (): array => TableExport::numbered(array_map(fn (array $r): array => [
                $r['unit'], $r['building'], $r['name'], $r['gender_label'], $r['capacity'], $r['occupied'], $r['available'], $r['is_active'] ? 'Aktif' : 'Nonaktif',
            ], $rows)),
            'portrait',
            footer: fn (): array => ['', 'Jumlah', '', '', '', $totalCapacity, $totalOccupied, max(0, $totalCapacity - $totalOccupied), ''],
        );
        if ($export !== null) {
            return $export;
        }

        return Inertia::render('admin/reports/dormitory', [
            'rooms' => $rows,
            'summary' => [
                'room_count' => count($rows),
                'capacity' => $totalCapacity,
                'occupied' => $totalOccupied,
                'available' => max(0, $totalCapacity - $totalOccupied),
            ],
            'units' => $this->activeUnits(),
            'filters' => [
                'unit_id' => $unitId,
                'gender' => $gender,
            ],
        ]);
    }

    public function library(Request $request): Response|SymfonyResponse
    {
        $unitId = $request->integer('unit_id') ?: null;
        $status = $request->string('status')->toString();

        $bookTotals = Book::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->selectRaw('COALESCE(SUM(stock), 0) as total_stock, COALESCE(SUM(available_stock), 0) as total_available')
            ->first();

        $loanSummary = BookLoan::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->selectRaw("SUM(CASE WHEN status = 'borrowed' THEN 1 ELSE 0 END) as active_loans, COALESCE(SUM(fine_amount), 0) as total_fines")
            ->first();

        $export = TableExport::respond(
            $request,
            'Laporan Peminjaman Perpustakaan',
            in_array($status, ['borrowed', 'returned'], true) ? ($status === 'borrowed' ? 'Masih dipinjam' : 'Sudah kembali') : 'Semua status',
            ['No', 'Unit', 'Kode buku', 'Judul buku', 'NIS', 'Peminjam', 'Dipinjam', 'Jatuh tempo', 'Kembali', 'Status', 'Denda'],
            fn (): array => TableExport::numbered(BookLoan::query()
                ->with(['unit:id,code', 'book:id,code,title', 'student:id,nis,name'])
                ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
                ->when(in_array($status, ['borrowed', 'returned'], true), fn (Builder $q) => $q->where('status', $status))
                ->orderBy('borrowed_on')->orderBy('id')->get()
                ->map(fn (BookLoan $l): array => [
                    $l->unit->code, $l->book->code, $l->book->title, $l->student->nis, $l->student->name,
                    $l->borrowed_on->format('d/m/Y'), $l->due_on->format('d/m/Y'), $l->returned_on?->format('d/m/Y'),
                    $l->status === 'borrowed' ? 'Dipinjam' : 'Kembali', Money::format((int) $l->fine_amount),
                ])),
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = BookLoan::query()
            ->with(['unit:id,code', 'book:id,code,title', 'student:id,nis,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(in_array($status, ['borrowed', 'returned'], true), fn (Builder $q) => $q->where('status', $status))
            ->orderByDesc('borrowed_on')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (BookLoan $l): array => [
            'id' => $l->id,
            'unit' => $l->unit->code,
            'book_title' => $l->book->title,
            'book_code' => $l->book->code,
            'student_name' => $l->student->name,
            'student_nis' => $l->student->nis,
            'borrowed_on' => $l->borrowed_on->toDateString(),
            'due_on' => $l->due_on->toDateString(),
            'returned_on' => $l->returned_on?->toDateString(),
            'status' => $l->status,
            'fine_amount' => $l->fine_amount,
        ], $paginator->items()));

        return Inertia::render('admin/reports/library', [
            'loans' => [
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'summary' => [
                'total_stock' => (int) ($bookTotals?->getAttribute('total_stock') ?? 0),
                'total_available' => (int) ($bookTotals?->getAttribute('total_available') ?? 0),
                'active_loans' => (int) ($loanSummary?->getAttribute('active_loans') ?? 0),
                'total_fines' => (int) ($loanSummary?->getAttribute('total_fines') ?? 0),
            ],
            'units' => $this->activeUnits(),
            'filters' => [
                'unit_id' => $unitId,
                'status' => $status,
            ],
        ]);
    }

    /**
     * @return list<array{id: int, code: string, name: string}>
     */
    private function activeUnits(): array
    {
        return array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all());
    }
}
