<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\EmploymentStatus;
use App\Http\Controllers\Controller;
use App\Models\JpRate;
use App\Models\StaffProfile;
use App\Services\Accounting\JpRateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akuntansi & Kas > Master Tarif JP: tarif honor per JP dan penerapan massal ke pegawai (ADR-074).
 */
class JpRateController extends Controller
{
    public function __construct(private readonly JpRateService $rates) {}

    public function index(): Response
    {
        return Inertia::render('admin/accounting/jp-rates', [
            'rates' => JpRate::query()->with('unit:id,code')->orderByDesc('is_active')->orderBy('name')->get()->map(fn (JpRate $r): array => [
                'id' => $r->id, 'name' => $r->name, 'amount' => $r->amount, 'is_active' => $r->is_active, 'unit_id' => $r->unit_id, 'unit' => $r->unit?->code,
                'employment_status' => $r->employment_status, 'employment_label' => $r->employment_status === null ? null : EmploymentStatus::tryFrom($r->employment_status)?->shortLabel(),
            ])->all(),
            'staffOptions' => StaffProfile::query()->with(['user:id,name', 'unit:id,code'])->whereNotNull('unit_id')
                ->whereHas('user', fn ($q) => $q->where('is_active', true))->get()
                ->sortBy(fn (StaffProfile $s): string => mb_strtolower($s->user->name))
                ->map(fn (StaffProfile $s): array => [
                    'id' => $s->id, 'name' => $s->user->name, 'unit_id' => $s->unit_id, 'unit' => $s->unit?->code,
                    'position' => $s->position, 'hourly_rate' => $s->hourly_rate,
                ])->values()->all(),
            'unitOptions' => CashAccountController::unitOptions(),
            'employmentOptions' => array_map(fn (EmploymentStatus $e): array => ['value' => $e->value, 'label' => $e->label()], EmploymentStatus::cases()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->rates->save($this->validated($request), CashAccountController::actor($request));

        return CashAccountController::done('Tarif JP disimpan.');
    }

    public function update(Request $request, JpRate $rate): RedirectResponse
    {
        $this->rates->save($this->validated($request), CashAccountController::actor($request), $rate);

        return CashAccountController::done('Tarif JP diperbarui.');
    }

    public function destroy(Request $request, JpRate $rate): RedirectResponse
    {
        $this->rates->delete($rate, CashAccountController::actor($request));

        return CashAccountController::done('Tarif JP dihapus. Tarif pegawai yang sudah diterapkan tidak berubah.');
    }

    public function apply(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jp_rate_id' => ['required', 'integer', Rule::exists('jp_rates', 'id')],
            'staff_ids' => ['required', 'array', 'min:1', 'max:500'],
            'staff_ids.*' => ['integer'],
        ], [], ['jp_rate_id' => 'tarif', 'staff_ids' => 'pegawai']);

        $count = $this->rates->apply(JpRate::query()->findOrFail((int) $data['jp_rate_id']), array_values(array_map('intval', $data['staff_ids'])), CashAccountController::actor($request));

        return CashAccountController::done($count === 0 ? 'Tarif pegawai terpilih sudah sama dengan tarif ini.' : "Tarif per JP diterapkan ke {$count} pegawai. Slip yang sudah ada tidak berubah.");
    }

    /**
     * @return array{name: string, amount: int, unit_id: int|null, employment_status: string|null, is_active: bool}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'employment_status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => 'nama', 'amount' => 'tarif per JP', 'unit_id' => 'unit', 'employment_status' => 'status ikatan kerja', 'is_active' => 'status']);

        return [
            'name' => trim((string) $data['name']), 'amount' => (int) $data['amount'],
            'unit_id' => isset($data['unit_id']) ? (int) $data['unit_id'] : null, 'employment_status' => isset($data['employment_status']) ? (string) $data['employment_status'] : null,
            'is_active' => (bool) $data['is_active'],
        ];
    }
}
