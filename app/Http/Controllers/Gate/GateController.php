<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Domain\Attendance\AttendanceClassifier;
use App\Enums\Feature;
use App\Enums\GateScanResult;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StaffGateScanResult;
use App\Enums\StudentCardKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gate\GateScanRequest;
use App\Http\Requests\Gate\LinkGateRfidRequest;
use App\Models\AcademicYear;
use App\Models\GateScan;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\GateScanService;
use App\Services\Attendance\SchoolCalendarService;
use App\Services\Attendance\StaffCardService;
use App\Services\Attendance\StudentCardService;
use App\Services\Features\FeatureFlags;
use App\Services\Settings\SettingsRepository;
use App\Services\Students\StudentService;
use App\Services\Users\StaffUserService;
use App\Support\Branding;
use App\Support\UnitScope;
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
        private readonly StaffCardService $staffCards,
        private readonly FeatureFlags $features,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->actor($request);
        $today = CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->toDateString();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $recentStudentScans = GateScan::query()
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
            ->map(function (GateScan $scan): array {
                $localTime = $scan->scanned_at->setTimezone(AttendanceClassifier::BUSINESS_TIMEZONE);

                return [
                    'key' => "student-{$scan->id}",
                    'id' => $scan->id,
                    'kind' => 'student',
                    'photo_url' => $this->photoUrl($scan->student),
                    'student_name' => $scan->student->name,
                    'nis' => $scan->student->nis,
                    'unit' => $scan->student->unit->code,
                    'classroom' => $scan->student->enrollments->first()?->classroom->name ?? '-',
                    'result' => $scan->result->value,
                    'result_label' => $scan->result->label(),
                    'time_label' => $localTime->format('H.i'),
                    '_sort_at' => $localTime->getTimestamp(),
                ];
            });

        $recentStaffScans = StaffAttendance::query()
            ->with([
                'user' => fn ($q) => $q->withTrashed()->with('staffProfile.unit'),
            ])
            ->whereDate('work_date', $today)
            ->where('source', 'gate')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(function (StaffAttendance $att): ?array {
                $staff = $att->user;
                $eventAt = $att->check_out_at ?? $att->check_in_at;

                if ($eventAt === null) {
                    return null;
                }

                $profile = $staff->staffProfile;
                $result = $att->check_out_at !== null
                    ? StaffGateScanResult::CheckOut
                    : ($att->status === 'late' ? StaffGateScanResult::Late : StaffGateScanResult::OnTime);
                $localTime = $eventAt->setTimezone(AttendanceClassifier::BUSINESS_TIMEZONE);

                return [
                    'key' => "staff-{$att->id}",
                    'id' => $att->id,
                    'kind' => 'staff',
                    'photo_url' => $this->staffPhotoUrl($staff),
                    'student_name' => $this->formatStaffName($staff),
                    'nis' => $profile->nip ?? '-',
                    'unit' => $profile->unit->code ?? 'Yayasan',
                    'classroom' => $profile?->position ?: 'Pegawai',
                    'result' => $result->value,
                    'result_label' => $result->label(),
                    'time_label' => $localTime->format('H.i'),
                    '_sort_at' => $localTime->getTimestamp(),
                ];
            })
            ->filter();

        $recentScans = $recentStudentScans
            ->concat($recentStaffScans)
            ->sortByDesc('_sort_at')
            ->take(10)
            ->map(function (array $row): array {
                unset($row['_sort_at']);

                return $row;
            })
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

        $canLinkStudents = $user->can(Permission::StudentsManage->value);
        $canLinkStaff = $this->canLinkStaff($user);

        return Inertia::render('gate/index', [
            'holidays' => $holidays,
            'canLinkCards' => $canLinkStudents || $canLinkStaff,
            'canLinkStudents' => $canLinkStudents,
            'canLinkStaff' => $canLinkStaff,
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

        $staffData = null;

        if ($outcome->staff !== null) {
            $staff = $outcome->staff;
            $staff->loadMissing('staffProfile.unit');
            $profile = $staff->staffProfile;

            $staffData = [
                'id' => $staff->id,
                'name' => $this->formatStaffName($staff),
                'short_name' => $staff->name,
                'nip' => $profile?->nip,
                'position' => $profile?->position,
                'unit' => $profile->unit->code ?? 'Yayasan',
                // Foto hanya dibuka bila scan mencatat presensi gerbang hari ini.
                'photo_url' => $outcome->staffAttendance !== null ? $this->staffPhotoUrl($staff) : null,
            ];
        }

        $tone = match ($outcome->result ?? $outcome->staffResult) {
            GateScanResult::OnTime,
            GateScanResult::CheckOut,
            StaffGateScanResult::OnTime,
            StaffGateScanResult::CheckOut => 'success',
            GateScanResult::Late,
            GateScanResult::Holiday,
            GateScanResult::Duplicate,
            StaffGateScanResult::Late,
            StaffGateScanResult::Duplicate,
            StaffGateScanResult::BlockedByAdminStatus => 'warning',
            default => 'error',
        };

        $actor = $this->actor($request);
        $canLinkAny = $actor->can(Permission::StudentsManage->value) || $this->canLinkStaff($actor);

        // ADR-038: kartu RFID belum terdaftar bisa langsung dihubungkan oleh petugas yang berizin.
        // ADR-071: begitu juga kartu RFID yang sudah dicabut (dipakai ulang untuk siswa/pegawai mana pun).
        $linkableUid = in_array($outcome->code, ['unregistered_card', 'revoked_card'], true) && $canLinkAny
            ? StudentCardService::rfidUidFromScan($request->string('token')->toString())
            : null;

        return response()->json([
            'accepted' => $outcome->accepted,
            'code' => $outcome->code,
            'message' => $outcome->message,
            'tone' => $tone,
            'time_label' => $outcome->timeLabel ?? CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->format('H.i'),
            'scan_id' => $outcome->scan?->id,
            'staff_attendance_id' => $outcome->staffAttendance?->id,
            'student' => $studentData,
            'staff' => $staffData,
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

    /** Pencarian pegawai aktif untuk menghubungkan kartu RFID dari layar gerbang (izin users.manage). */
    public function searchStaff(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->canLinkStaff($actor), 403);

        $term = trim($request->string('q')->toString());

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $boundUnitId = UnitScope::boundUnitId($actor);

        $rows = StaffUserService::staffQuery()
            ->with([
                'staffProfile.unit:id,code',
                'activeStaffCard:id,user_id',
            ])
            ->where('is_active', true)
            ->when(
                $boundUnitId !== null,
                fn ($q) => $q->whereHas('staffProfile', fn ($p) => $p->where('unit_id', $boundUnitId)),
            )
            ->where(function ($q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhereHas('staffProfile', fn ($p) => $p->where('nip', 'like', "%{$term}%"));
            })
            ->orderBy('name')
            ->limit(10)
            ->get()
            ->map(function (User $staff): array {
                $profile = $staff->staffProfile;

                return [
                    'id' => $staff->id,
                    'name' => $this->formatStaffName($staff),
                    'nip' => $profile?->nip,
                    'position' => $profile?->position,
                    'unit' => $profile->unit->code ?? 'Yayasan',
                    'has_rfid' => $staff->activeStaffCard !== null,
                ];
            })
            ->values()
            ->all();

        return response()->json(['data' => $rows]);
    }

    /** Menghubungkan kartu RFID yang baru ditempel ke siswa atau pegawai. */
    public function linkRfid(LinkGateRfidRequest $request): JsonResponse
    {
        $actor = $this->actor($request);

        if ($request->filled('staff_id')) {
            abort_unless($this->canLinkStaff($actor), 403);

            $staff = StaffUserService::staffQuery()
                ->where('is_active', true)
                ->with('staffProfile')
                ->find($request->integer('staff_id'));

            if ($staff === null) {
                return response()->json(['message' => 'Pegawai aktif tidak ditemukan.'], 422);
            }

            Gate::authorize('update', $staff);
            abort_unless(UnitScope::allows($actor, $staff->staffProfile?->unit_id), 403);

            try {
                $this->staffCards->register($staff, $request->string('uid')->toString(), $actor);
            } catch (DomainException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return response()->json(['message' => "Kartu RFID terhubung ke {$staff->name}. Silakan tempel kartu sekali lagi untuk presensi."]);
        }

        /** @var Student $student */
        $student = Student::query()->findOrFail($request->integer('student_id'));
        Gate::authorize('update', $student);

        try {
            $this->cards->registerRfid($student, $request->string('uid')->toString(), $actor);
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

    /**
     * Foto pegawai untuk layar sambutan gerbang. Petugas gerbang tidak punya izin
     * `users.view`, jadi akses dibatasi ke pegawai yang tercatat presensi gerbang hari ini.
     */
    public function staffPhoto(User $staffUser): StreamedResponse
    {
        $today = CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->toDateString();
        $staffUser->loadMissing('staffProfile');
        $path = $staffUser->staffProfile?->photo_path;
        $disk = Storage::disk('local');

        abort_unless(
            $path !== null
                && $disk->exists($path)
                && StaffAttendance::query()
                    ->where('user_id', $staffUser->id)
                    ->whereDate('work_date', $today)
                    ->where('source', 'gate')
                    ->exists(),
            404,
        );

        return $disk->response($path, null, [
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

    private function staffPhotoUrl(User $staff): ?string
    {
        $staff->loadMissing('staffProfile');
        $path = $staff->staffProfile?->photo_path;

        return $path !== null && Storage::disk('local')->exists($path)
            ? route('gate.staff-photo', ['staffUser' => $staff->id])
            : null;
    }

    /** ADR-071: kartu pegawai hanya bisa ditautkan bila berizin users.manage dan fitur Absensi Pegawai aktif. */
    private function canLinkStaff(User $user): bool
    {
        return $user->can(Permission::UsersManage->value)
            && $this->features->enabled(Feature::StaffAttendance);
    }

    private function formatStaffName(User $staff): string
    {
        $profile = $staff->staffProfile;
        $baseName = trim(implode(' ', array_filter([$profile?->title_prefix, $staff->name])));

        return $profile?->title_suffix ? "{$baseName}, {$profile->title_suffix}" : $baseName;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
