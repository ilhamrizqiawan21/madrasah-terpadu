<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BiometricLog;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\BiometricLogService;
use App\Support\AppTimezone;
use App\Support\Paginated;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Absensi > Mesin Sidik Jari (log mesin biometrik).
 */
class BiometricLogController extends Controller
{
    private const PERSON_TYPES = ['staff' => 'Pegawai', 'student' => 'Siswa'];

    private const DIRECTIONS = ['in' => 'Masuk', 'out' => 'Pulang'];

    private const VERIFY_MODES = ['fingerprint' => 'Sidik Jari', 'face' => 'Wajah', 'card' => 'Kartu'];

    private const SYNC_STATUSES = ['recorded' => 'Tercatat', 'matched' => 'Cocok', 'ignored' => 'Diabaikan'];

    public function __construct(private readonly BiometricLogService $service) {}

    public function index(Request $request): Response
    {
        $contextUnitCode = SchoolContext::resolve($request->session())['unit'];
        $unitId = $request->filled('unit_id')
            ? $request->integer('unit_id')
            : ($contextUnitCode !== null ? Unit::query()->where('code', $contextUnitCode)->value('id') : null);
        $unitId = is_int($unitId) ? $unitId : null;

        $date = $request->string('date')->trim()->toString();
        $direction = $request->string('direction')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $logs = BiometricLog::query()
            ->with('unit:id,code,name')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($date !== '', fn (Builder $q) => $q->whereDate('scanned_at', $date))
            ->when(array_key_exists($direction, self::DIRECTIONS), fn (Builder $q) => $q->where('direction', $direction))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('person_name', 'like', "%{$search}%")
                        ->orWhere('device_name', 'like', "%{$search}%")
                        ->orWhere('device_pin', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (BiometricLog $log): array => [
                'id' => $log->id,
                'unit_id' => $log->unit_id,
                'unit' => $log->unit->code,
                'device_name' => $log->device_name,
                'device_pin' => $log->device_pin,
                'person_name' => $log->person_name,
                'person_type' => $log->person_type,
                'person_type_label' => self::PERSON_TYPES[$log->person_type] ?? $log->person_type,
                'scanned_date' => $log->scanned_at->toDateString(),
                'scanned_time' => $log->scanned_at->format('H:i'),
                'direction' => $log->direction,
                'direction_label' => self::DIRECTIONS[$log->direction] ?? $log->direction,
                'verify_mode' => $log->verify_mode,
                'verify_mode_label' => self::VERIFY_MODES[$log->verify_mode] ?? $log->verify_mode,
                'sync_status' => $log->sync_status,
                'sync_status_label' => self::SYNC_STATUSES[$log->sync_status] ?? $log->sync_status,
            ]);

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->values()
            ->all();

        $now = now(AppTimezone::name());

        return Inertia::render('admin/attendance/biometric-logs', [
            'logs' => Paginated::props($logs),
            'units' => $units,
            'defaults' => [
                'scanned_date' => $now->toDateString(),
                'scanned_time' => $now->format('H:i'),
            ],
            'filters' => [
                'unit_id' => $unitId,
                'date' => $date,
                'direction' => $direction,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'device_name' => ['required', 'string', 'max:80'],
            'device_pin' => ['required', 'string', 'max:40'],
            'person_name' => ['required', 'string', 'max:120'],
            'person_type' => ['required', Rule::in(array_keys(self::PERSON_TYPES))],
            'scanned_date' => ['required', 'date'],
            'scanned_time' => ['required', 'date_format:H:i'],
            'direction' => ['required', Rule::in(array_keys(self::DIRECTIONS))],
            'verify_mode' => ['required', Rule::in(array_keys(self::VERIFY_MODES))],
        ], [], [
            'unit_id' => 'unit',
            'device_name' => 'nama mesin',
            'device_pin' => 'PIN mesin',
            'person_name' => 'nama',
            'person_type' => 'jenis pengguna',
            'scanned_date' => 'tanggal scan',
            'scanned_time' => 'jam scan',
            'direction' => 'arah',
            'verify_mode' => 'metode verifikasi',
        ]);

        $this->service->record([
            'unit_id' => (int) $data['unit_id'],
            'device_name' => trim((string) $data['device_name']),
            'device_pin' => trim((string) $data['device_pin']),
            'person_name' => trim((string) $data['person_name']),
            'person_type' => (string) $data['person_type'],
            'scanned_at' => "{$data['scanned_date']} {$data['scanned_time']}:00",
            'direction' => (string) $data['direction'],
            'verify_mode' => (string) $data['verify_mode'],
            'sync_status' => 'recorded',
        ], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Log biometrik dicatat.']);

        return back();
    }

    public function updateStatus(Request $request, BiometricLog $biometricLog): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $request->validate([
            'sync_status' => ['required', Rule::in(array_keys(self::SYNC_STATUSES))],
        ], [], [
            'sync_status' => 'status sinkronisasi',
        ]);

        $this->service->updateStatus($biometricLog, (string) $data['sync_status'], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Status log biometrik diperbarui.']);

        return back();
    }

    public function destroy(Request $request, BiometricLog $biometricLog): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->delete($biometricLog, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Log biometrik dihapus.']);

        return back();
    }
}
