<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttendanceHoursRequest;
use App\Http\Resources\UnitResource;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\UnitService;
use App\Support\AttendanceHours;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Absensi > Jam Absensi per unit sekolah.
 */
class AttendanceHoursController extends Controller
{
    public function __construct(private readonly UnitService $service) {}

    public function index(): Response
    {
        $units = Unit::query()->orderBy('code')->get();

        return Inertia::render('admin/attendance/hours', [
            'units' => UnitResource::collection($units)->resolve(),
            'defaultAttendance' => AttendanceHours::defaults(),
        ]);
    }

    public function update(AttendanceHoursRequest $request, Unit $unit): RedirectResponse
    {
        $this->service->updateAttendanceHours($unit, $request->attendanceHours(), $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Jam absensi unit {$unit->code} berhasil diperbarui."]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
