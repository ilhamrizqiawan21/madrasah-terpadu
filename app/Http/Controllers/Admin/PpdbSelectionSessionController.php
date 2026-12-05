<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppdb\AssignPpdbInterviewRequest;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\User;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class PpdbSelectionSessionController extends Controller
{
    public function __construct(
        private readonly PpdbSelectionSessionService $sessions,
        private readonly PpdbEntranceBillService $entranceBills,
    ) {}

    public function configureFlow(Request $request, PpdbWave $wave): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'flow' => ['required', 'string', Rule::in(array_column(PpdbFlow::cases(), 'value'))],
            'selection_booking_deadline' => ['nullable', 'date'],
        ]);

        $flow = PpdbFlow::from((string) $data['flow']);
        $deadline = isset($data['selection_booking_deadline']) && $data['selection_booking_deadline'] !== ''
            ? CarbonImmutable::parse((string) $data['selection_booking_deadline'], AppTimezone::name())
            : null;

        $this->sessions->configureFlow($wave, $flow, $deadline, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan jadwal seleksi disimpan.']);

        return back();
    }

    public function configureEntranceFee(Request $request, PpdbWave $wave): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'components' => ['required', 'array:L,P'],
            'components.L' => ['required', 'array', 'min:1', 'max:20'],
            'components.P' => ['required', 'array', 'min:1', 'max:20'],
            'components.*.*.name' => ['required', 'string', 'max:100'],
            'components.*.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'spp_fee_type_id' => ['nullable', 'integer', 'min:1'],
            'spp_amount' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
        ], attributes: [
            'components.*.*.name' => 'nama komponen',
            'components.*.*.amount' => 'nominal komponen',
            'spp_amount' => 'nominal SPP',
        ]);

        $components = [];
        foreach (['L', 'P'] as $gender) {
            $components[$gender] = array_values(array_map(static fn (array $line): array => [
                'name' => (string) $line['name'], 'amount' => (int) $line['amount'],
            ], $data['components'][$gender]));
        }
        $sppTypeId = isset($data['spp_fee_type_id']) ? (int) $data['spp_fee_type_id'] : null;
        $this->entranceBills->configureComponents($wave, $components, $actor, $sppTypeId,
            $sppTypeId !== null && isset($data['spp_amount']) ? (int) $data['spp_amount'] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Uang pangkal disimpan.']);

        return back();
    }

    public function configureInterview(Request $request, PpdbWave $wave): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'hours' => ['required', 'array'],
            'hours.*' => ['array', 'max:11'],
            'hours.*.*' => ['string', 'date_format:H:i'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'window_days' => ['required', 'integer', 'min:1', 'max:15'],
        ]);

        $hours = [];
        foreach ((array) $data['hours'] as $day => $times) {
            $hours[(int) $day] = array_values(array_map('strval', (array) $times));
        }

        $this->sessions->configureInterview($wave, $hours, (int) $data['capacity'], (int) $data['window_days'], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan wawancara disimpan.']);

        return back();
    }

    public function storeSession(Request $request, PpdbWave $wave): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $this->sessions->save(
            wave: $wave,
            session: null,
            startsAt: CarbonImmutable::parse((string) $data['starts_at'], AppTimezone::name()),
            endsAt: CarbonImmutable::parse((string) $data['ends_at'], AppTimezone::name()),
            isActive: (bool) ($data['is_active'] ?? true),
            actor: $actor,
            capacity: (int) $data['capacity'],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal ditambahkan.']);

        return back();
    }

    public function updateSession(Request $request, PpdbSelectionSession $session): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $session->loadMissing('wave');
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->sessions->save(
            wave: $session->wave,
            session: $session,
            startsAt: CarbonImmutable::parse((string) $data['starts_at'], AppTimezone::name()),
            endsAt: CarbonImmutable::parse((string) $data['ends_at'], AppTimezone::name()),
            isActive: (bool) $data['is_active'],
            actor: $actor,
            capacity: (int) $data['capacity'],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal diperbarui.']);

        return back();
    }

    public function recordAttendance(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'attendance' => ['required', 'string', Rule::in([SelectionAttendance::Present->value, SelectionAttendance::Absent->value])],
        ]);

        $this->sessions->recordAttendance($applicant, SelectionAttendance::from((string) $data['attendance']), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kehadiran dicatat.']);

        return back();
    }

    public function place(AssignPpdbInterviewRequest $request, PpdbApplicant $applicant): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $this->sessions->place($applicant, [(string) $data['date'], (string) $data['time']], (string) $data['reason'], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal pendaftar ditetapkan.']);

        return back();
    }

    public function reschedule(AssignPpdbInterviewRequest $request, PpdbApplicant $applicant): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $slot = isset($data['selection_session_id'])
            ? PpdbSelectionSession::query()->findOrFail((int) $data['selection_session_id'])
            : [(string) $data['date'], (string) $data['time']];
        $this->sessions->reschedule($applicant, $slot, (string) $data['reason'], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pendaftar dipindah ke jadwal baru.']);

        return back();
    }
}
