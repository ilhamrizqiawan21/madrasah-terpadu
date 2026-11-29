<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Domain\Attendance\AttendanceClassifier;
use App\Enums\GateScanResult;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gate\GateScanRequest;
use App\Models\AcademicYear;
use App\Models\GateScan;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\GateScanService;
use App\Services\Settings\SettingsRepository;
use App\Services\Students\StudentService;
use App\Support\Branding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GateController extends Controller
{
    public function __construct(
        private readonly GateScanService $gateScan,
        private readonly SettingsRepository $settings,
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

        return Inertia::render('gate/index', [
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
                'photo_url' => $this->photoUrl($student),
            ];
        }

        $tone = match ($outcome->result) {
            GateScanResult::OnTime, GateScanResult::CheckOut => 'success',
            GateScanResult::Late => 'warning',
            default => 'error',
        };

        return response()->json([
            'accepted' => $outcome->accepted,
            'code' => $outcome->code,
            'message' => $outcome->message,
            'tone' => $tone,
            'time_label' => $outcome->timeLabel ?? CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE)->format('H.i'),
            'scan_id' => $outcome->scan?->id,
            'student' => $studentData,
        ]);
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
