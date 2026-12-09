<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AllowanceType;
use App\Models\StaffAllowance;
use App\Models\StaffProfile;
use App\Services\Accounting\AllowanceService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akuntansi & Kas > Master Tunjangan: jenis tunjangan dan penugasannya ke pegawai (ADR-073).
 */
class AllowanceController extends Controller
{
    public function __construct(private readonly AllowanceService $allowances) {}

    public function index(Request $request): Response
    {
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();
        $history = $request->boolean('riwayat');

        $types = AllowanceType::query()->with('unit:id,code')->withCount(['assignments as active_count' => fn ($q) => $q
            ->whereDate('starts_on', '<=', $today)->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))])
            ->orderByDesc('is_active')->orderBy('name')->get();

        $assignments = StaffAllowance::query()->with(['type:id,name,default_amount', 'staff.user:id,name', 'staff.unit:id,code'])
            ->when(! $history, fn ($q) => $q->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today)))
            ->orderBy('staff_profile_id')->orderByDesc('starts_on')->limit(500)->get();

        return Inertia::render('admin/accounting/allowances', [
            'types' => $types->map(fn (AllowanceType $t): array => [
                'id' => $t->id, 'name' => $t->name, 'default_amount' => $t->default_amount, 'source' => $t->source,
                'is_active' => $t->is_active, 'unit_id' => $t->unit_id, 'unit' => $t->unit?->code, 'active_count' => (int) $t->getAttribute('active_count'),
                'can_delete' => $this->allowances->typeDeletable($t),
            ])->all(),
            'assignments' => $assignments->map(fn (StaffAllowance $a): array => [
                'id' => $a->id, 'type' => $a->type->name, 'staff' => $a->staff->user->name, 'unit' => $a->staff->unit?->code, 'can_delete' => $this->allowances->assignmentDeletable($a),
                'amount' => $a->effectiveAmount(), 'custom' => $a->amount !== null,
                'starts_on' => $a->starts_on->toDateString(), 'ends_on' => $a->ends_on?->toDateString(),
                'active' => $a->starts_on->toDateString() <= $today && ($a->ends_on === null || $a->ends_on->toDateString() >= $today),
            ])->all(),
            'staffOptions' => StaffProfile::query()->with(['user:id,name', 'unit:id,code'])->whereNotNull('unit_id')
                ->whereHas('user', fn ($q) => $q->where('is_active', true))->get()
                ->sortBy(fn (StaffProfile $s): string => mb_strtolower($s->user->name))
                ->map(fn (StaffProfile $s): array => ['id' => $s->id, 'name' => $s->user->name, 'unit_id' => $s->unit_id, 'unit' => $s->unit?->code, 'position' => $s->position])->values()->all(),
            'unitOptions' => CashAccountController::unitOptions(),
            'sources' => AllowanceType::SOURCES,
            'history' => $history,
            'today' => $today,
        ]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        $this->allowances->saveType($this->validateType($request), CashAccountController::actor($request));

        return CashAccountController::done('Jenis tunjangan disimpan.');
    }

    public function updateType(Request $request, AllowanceType $type): RedirectResponse
    {
        $this->allowances->saveType($this->validateType($request), CashAccountController::actor($request), $type);

        return CashAccountController::done('Jenis tunjangan diperbarui.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'allowance_type_id' => ['required', 'integer', Rule::exists('allowance_types', 'id')],
            'staff_ids' => ['required', 'array', 'min:1', 'max:300'],
            'staff_ids.*' => ['integer'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['allowance_type_id' => 'jenis tunjangan', 'staff_ids' => 'pegawai', 'amount' => 'nominal', 'starts_on' => 'tanggal mulai', 'ends_on' => 'tanggal akhir']);

        $count = $this->allowances->assign(
            AllowanceType::query()->findOrFail((int) $data['allowance_type_id']),
            array_values(array_map('intval', $data['staff_ids'])),
            isset($data['amount']) ? (int) $data['amount'] : null,
            CarbonImmutable::parse((string) $data['starts_on']),
            isset($data['ends_on']) ? CarbonImmutable::parse((string) $data['ends_on']) : null,
            CashAccountController::actor($request),
        );

        return CashAccountController::done($count === 0 ? 'Semua pegawai terpilih sudah memiliki tunjangan ini pada rentang itu.' : "Tunjangan ditugaskan ke {$count} pegawai.");
    }

    public function updateAssignment(Request $request, StaffAllowance $assignment): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['amount' => 'nominal', 'starts_on' => 'tanggal mulai', 'ends_on' => 'tanggal akhir']);
        $this->allowances->updateAssignment(
            $assignment, isset($data['amount']) ? (int) $data['amount'] : null, CarbonImmutable::parse((string) $data['starts_on']),
            isset($data['ends_on']) ? CarbonImmutable::parse((string) $data['ends_on']) : null, CashAccountController::actor($request),
        );

        return CashAccountController::done('Penugasan tunjangan diperbarui. Tekan "Ambil tunjangan" di Penggajian untuk memperbarui draf.');
    }

    public function destroyAssignment(Request $request, StaffAllowance $assignment): RedirectResponse
    {
        $this->allowances->deleteAssignment($assignment, CashAccountController::actor($request));

        return CashAccountController::done('Penugasan tunjangan dihapus.');
    }

    public function destroyType(Request $request, AllowanceType $type): RedirectResponse
    {
        $this->allowances->deleteType($type, CashAccountController::actor($request));

        return CashAccountController::done('Jenis tunjangan dihapus.');
    }

    public function end(Request $request, StaffAllowance $assignment): RedirectResponse
    {
        $data = $request->validate(['ends_on' => ['required', 'date_format:Y-m-d']], [], ['ends_on' => 'tanggal akhir']);
        $this->allowances->end($assignment, CarbonImmutable::parse((string) $data['ends_on']), CashAccountController::actor($request));

        return CashAccountController::done('Penugasan tunjangan diakhiri. Riwayat tetap tersimpan.');
    }

    /**
     * @return array{name: string, default_amount: int, source: string, unit_id: int|null, is_active: bool}
     */
    private function validateType(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'default_amount' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'source' => ['required', Rule::in(array_keys(AllowanceType::SOURCES))],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => 'nama', 'default_amount' => 'nominal bawaan', 'source' => 'cara pemberian', 'unit_id' => 'unit', 'is_active' => 'status']);

        return [
            'name' => trim((string) $data['name']), 'default_amount' => (int) $data['default_amount'], 'source' => (string) $data['source'],
            'unit_id' => isset($data['unit_id']) ? (int) $data['unit_id'] : null, 'is_active' => (bool) $data['is_active'],
        ];
    }
}
