<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Domain\Attendance\AttendanceClassifier;
use App\Enums\GateScanResult;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StudentCardKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gate\GateScanRequest;
use App\Http\Requests\Gate\LinkGateRfidRequest;
use App\Models\AcademicYear;
use App\Models\GateScan;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\GateScanService;
use App\Services\Attendance\SchoolCalendarService;
use App\Services\Attendance\StudentCardService;
use App\Services\Settings\SettingsRepository;
use App\Services\Students\StudentService;
use App\Support\Branding;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GateController extends Controller
{
    public function __construct(
        private readonly GateScanService $gateScan,
        private readonly SettingsRepository $settings,
        private readonly SchoolCalendarService $calendar,
        private readonly StudentCardService $cards,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->actor($request);
        $today = CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->toDateString();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $recentScans = GateScan::query()
            ->with([
                'student.unit',
                'student.enrollments' => fn (HasMany $q) => $activeYearId !== null
                    ? $q->where('academic_year_id', $activeYearId)->with('classroom')
                    : $q->whereRaw('1 = 0'),
            ])
            ->whereDate('school_date', $today)
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (GateScan $scan): array => [
                'id' => $scan->id,
                'photo_url' => $this->photoUrl($scan->student),
                'student_name' => $scan->student->name,
                'nis' => $scan->student->nis,
                'unit' => $scan->student->unit->code,
                'classroom' => $scan->student->enrollments->first()?->classroom->name ?? '-',
                'result' => $scan->result->value,
                'result_label' => $scan->result->label(),
                'time_label' => $scan->scanned_at->setTimezone(AttendanceClassifier::BUSINESS_TIMEZONE)->format('H.i'),
            ])
            ->values()
            ->all();

        $counts = GateScan::query()
            ->whereDate('school_date', $today)
            ->selectRaw('result, count(distinct student_id) as total')
            ->groupBy('result')
            ->pluck('total', 'result');

        $identity = $this->settings->identity();

        // Spanduk "hari ini libur" sejak halaman dibuka (per unit aktif).
        $holidays = Unit::query()->where('is_active', true)->orderBy('id')->get()
            ->map(fn (Unit $unit): ?array => ($label = $this->calendar->holidayLabel($unit, $today)) !== null
                ? ['unit' => $unit->code, 'label' => $label]
                : null)
            ->filter()
            ->values()
            ->all();

        return Inertia::render('gate/index', [
            'holidays' => $holidays,
            'canLinkCards' => $user->can(Permission::StudentsManage->value),
            'schoolName' => $identity['app_name'] ?: $identity['foundation_name'],
            'operatorName' => $user->name,
            'hasAdminAccess' => $user->hasAnyRole(array_map(fn (Role $r): string => $r->value, Role::adminArea())),
            'recentScans' => $recentScans,
            'todayStats' => [
                'on_time' => (int) ($counts[GateScanResult::OnTime->value] ?? 0),
                'late' => (int) ($counts[GateScanResult::Late->value] ?? 0),
                'check_out' => (int) ($counts[GateScanResult::CheckOut->value] ?? 0),
            ],
            'logoUrl' => Branding::assetUrl('logo', $identity['logo_path']),
        ]);
    }

    public function scan(GateScanRequest $request): JsonResponse
    {
        $outcome = $this->gateScan->scan(
            rawToken: $request->string('token')->toString(),
            actor: $this->actor($request),
            deviceLabel: $request->string('device_label')->toString() ?: 'Gerbang',
        );

        $studentData = null;

        if ($outcome->student !== null) {
            $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
            $student = $outcome->student;

            if ($activeYearId !== null) {
                $student->loadMissing([
                    'unit',
                    'enrollments' => fn (HasMany $q) => $q->where('academic_year_id', $activeYearId)->with('classroom'),
                ]);
            }

            $studentData = [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'unit' => $student->unit->code,
                'classroom' => $student->enrollments->first()?->classroom->name ?? '-',
                // Foto hanya bisa dibuka untuk siswa yang sudah scan hari ini; kartu dicabut tidak menulis scan.
                'photo_url' => $outcome->scan !== null ? $this->photoUrl($student) : null,
            ];
        }

        $tone = match ($outcome->result) {
            GateScanResult::OnTime, GateScanResult::CheckOut => 'success',
            GateScanResult::Late, GateScanResult::Holiday, GateScanResult::Duplicate => 'warning',
            default => 'error',
        };

        // ADR-038: kartu RFID belum terdaftar bisa langsung dihubungkan oleh petugas yang berizin.
        // ADR-071: begitu juga kartu RFID yang sudah dicabut (dipakai ulang untuk siswa mana pun).
        $linkableUid = in_array($outcome->code, ['unregistered_card', 'revoked_card'], true)
            && $this->actor($request)->can(Permission::StudentsManage->value)
            ? StudentCardService::rfidUidFromScan($request->string('token')->toString())
            : null;

        return response()->json([
            'accepted' => $outcome->accepted,
            'code' => $outcome->code,
            'message' => $outcome->message,
            'tone' => $tone,
            'time_label' => $outcome->timeLabel ?? CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->format('H.i'),
            'scan_id' => $outcome->scan?->id,
            'student' => $studentData,
            'linkable_uid' => $linkableUid,
        ]);
    }

    /** Pencarian siswa untuk menghubungkan kartu RFID dari layar gerbang (izin students.manage). */
    public function searchStudents(Request $request): JsonResponse
    {
        $term = trim($request->string('q')->toString());

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $rows = Student::query()
            ->with([
                'unit:id,code',
                'activeCards:id,student_id,kind',
                'enrollments' => fn (HasMany $q) => $activeYearId !== null
                    ? $q->where('academic_year_id', $activeYearId)->with('classroom:id,name')
                    : $q->whereRaw('1 = 0'),
            ])
            ->where('status', 'active')
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('nis', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit(10)
            ->get()
            ->map(fn (Student $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'nis' => $s->nis,
                'unit' => $s->unit->code,
                'classroom' => $s->enrollments->first()?->classroom->name ?? '-',
                'has_rfid' => $s->activeCards->contains(fn ($c) => $c->kind === StudentCardKind::Rfid),
            ])
            ->values()
            ->all();

        return response()->json(['data' => $rows]);
    }

    /** Menghubungkan kartu RFID yang baru ditempel ke siswa; kartu QR siswa tetap aktif. */
    public function linkRfid(LinkGateRfidRequest $request): JsonResponse
    {
        /** @var Student $student */
        $student = Student::query()->findOrFail($request->integer('student_id'));
        Gate::authorize('update', $student);

        try {
            $this->cards->registerRfid($student, $request->string('uid')->toString(), $this->actor($request));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => "Kartu RFID terhubung ke {$student->name}. Silakan tempel kartu sekali lagi untuk presensi."]);
    }

    /**
     * Foto siswa untuk layar sambutan gerbang. Petugas gerbang tidak punya izin
     * `students.view`, jadi akses dibatasi ke siswa yang sudah scan hari ini.
     */
    public function photo(Student $student): StreamedResponse
    {
        $today = CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->toDateString();
        $disk = Storage::disk(StudentService::DISK);

        abort_unless(
            $student->photo_path !== null
                && $disk->exists($student->photo_path)
                && GateScan::query()->where('student_id', $student->id)->whereDate('school_date', $today)->exists(),
            404,
        );

        return $disk->response($student->photo_path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function photoUrl(Student $student): ?string
    {
        return $student->photo_path !== null
            ? route('gate.photo', ['student' => $student->id])
            : null;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
