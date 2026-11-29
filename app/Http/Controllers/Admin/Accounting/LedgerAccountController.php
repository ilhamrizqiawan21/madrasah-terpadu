<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Models\LedgerAccount;
use App\Models\LedgerMapping;
use App\Services\Accounting\LedgerAccountService;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi > Akun Rekening (bagan akun berpasangan) dan Pemetaan Akun Biaya (ADR-037).
 */
class LedgerAccountController extends Controller
{
    public function __construct(private readonly LedgerAccountService $accounts) {}

    public function index(Request $request): Response|HttpResponse
    {
        $unitId = $request->integer('unit') ?: null;
        $type = array_key_exists($request->string('type')->toString(), LedgerAccount::TYPES) ? $request->string('type')->toString() : null;
        $search = trim($request->string('search')->toString());

        if ($unitId === null) {
            foreach (CashAccountController::unitOptions() as $option) {
                $this->accounts->ensureDefaults((int) $option['value']);
            }
        } else {
            $this->accounts->ensureDefaults($unitId);
        }

        if ($export = TableExport::respond(
            $request, 'Akun Rekening', 'Bagan akun pembukuan', ['Unit', 'Kode', 'Nama akun', 'Jenis', 'Status'],
            fn (): array => array_values($this->query($unitId, $type, $search)->with('unit:id,code')->get()
                ->map(fn (LedgerAccount $a): array => [$a->unit->code, $a->code, $a->name, LedgerAccount::TYPES[$a->type], $a->is_active ? 'Aktif' : 'Nonaktif'])->all()),
            'portrait',
        )) {
            return $export;
        }

        $paginator = $this->query($unitId, $type, $search)->with('unit:id,code,name')->paginate(50)->withQueryString();
        $used = LedgerMapping::query()->whereIn('ledger_account_id', array_map(static fn (LedgerAccount $a): int => $a->id, $paginator->items()))
            ->pluck('ledger_account_id')->flip()->all();

        return Inertia::render('admin/accounting/ledger-accounts', [
            'rows' => [
                'data' => array_values(array_map(fn (LedgerAccount $a): array => [
                    'id' => $a->id, 'unit_id' => $a->unit_id, 'unit_name' => $a->unit->name, 'code' => $a->code, 'name' => $a->name,
                    'type' => $a->type, 'is_active' => $a->is_active, 'is_system' => $a->system_key !== null, 'mapped' => isset($used[$a->id]),
                ], $paginator->items())),
                'meta' => [
                    'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
                ],
            ],
            'filters' => ['search' => $search, 'unit' => $unitId, 'type' => $type],
            'unitOptions' => CashAccountController::unitOptions(),
            'typeOptions' => self::typeOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->accounts->create($this->data($request, null) + ['unit_id' => $this->unitFrom($request)], CashAccountController::actor($request));

        return CashAccountController::done('Akun ditambahkan.');
    }

    public function update(Request $request, LedgerAccount $account): RedirectResponse
    {
        $this->accounts->update($account, $this->data($request, $account), CashAccountController::actor($request));

        return CashAccountController::done('Akun diperbarui.');
    }

    public function destroy(Request $request, LedgerAccount $account): RedirectResponse
    {
        $this->accounts->delete($account, CashAccountController::actor($request));

        return CashAccountController::done('Akun dihapus.');
    }

    public function mappings(Request $request): Response
    {
        $unitId = $request->integer('unit') ?: $this->firstUnitId();
        $this->accounts->ensureDefaults($unitId);

        $ledger = LedgerAccount::query()->where('unit_id', $unitId)->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('system_key')->orWhereNotIn('system_key', ['kas', 'bank']))
            ->orderBy('code')->orderBy('id')->get();
        $defaults = LedgerAccount::query()->where('unit_id', $unitId)->whereNotNull('system_key')->get()->keyBy('system_key');
        $mapped = LedgerMapping::query()->where('unit_id', $unitId)->pluck('ledger_account_id', 'cash_account_id')->all();

        $rows = CashAccount::query()->where('unit_id', $unitId)->where('is_active', true)
            ->orderBy('direction')->orderBy('code')->orderBy('name')->orderBy('id')->get()
            ->map(function (CashAccount $c) use ($defaults, $mapped): array {
                $default = $defaults[LedgerAccountService::defaultKeyFor($c->direction, $c->system_key)];

                return [
                    'id' => $c->id, 'name' => $c->label(), 'direction' => $c->direction,
                    'ledger_account_id' => $mapped[$c->id] ?? null, 'default_label' => $default->label(),
                ];
            })->values()->all();

        return Inertia::render('admin/accounting/ledger-mappings', [
            'unitId' => $unitId,
            'unitOptions' => CashAccountController::unitOptions(),
            'rows' => $rows,
            'ledgerOptions' => $ledger->map(fn (LedgerAccount $a): array => ['value' => (string) $a->id, 'label' => $a->label().' ('.LedgerAccount::TYPES[$a->type].')'])->values()->all(),
        ]);
    }

    public function updateMapping(Request $request, CashAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'ledger_account_id' => ['nullable', 'integer', Rule::exists('ledger_accounts', 'id')->where('unit_id', $account->unit_id)],
        ], [], ['ledger_account_id' => 'akun pembukuan']);

        $target = isset($data['ledger_account_id']) ? LedgerAccount::query()->findOrFail((int) $data['ledger_account_id']) : null;
        $this->accounts->map($account, $target, CashAccountController::actor($request));

        return CashAccountController::done($target === null ? 'Pemetaan dikembalikan ke akun bawaan.' : 'Pemetaan disimpan.');
    }

    /**
     * @return Builder<LedgerAccount>
     */
    private function query(?int $unitId, ?string $type, string $search): Builder
    {
        return LedgerAccount::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($type !== null, fn (Builder $q) => $q->where('type', $type))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('name', "%{$search}%")->orWhereLike('code', "%{$search}%")))
            ->orderBy('unit_id')->orderBy('code')->orderBy('id');
    }

    /**
     * @return array{code: string, name: string, type: string, is_active: bool}
     */
    private function data(Request $request, ?LedgerAccount $account): array
    {
        $unitId = $account instanceof LedgerAccount ? $account->unit_id : $this->unitFrom($request);
        $data = $request->validate([
            'unit_id' => [$account === null ? 'required' : 'nullable', 'integer'],
            'code' => ['required', 'string', 'max:20', Rule::unique('ledger_accounts', 'code')->where('unit_id', $unitId)->ignore($account?->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(LedgerAccount::TYPES))],
            'is_active' => ['required', 'in:0,1'],
        ], [], ['unit_id' => 'unit', 'code' => 'kode', 'name' => 'nama akun', 'type' => 'jenis', 'is_active' => 'status']);

        return [
            'code' => trim((string) $data['code']), 'name' => trim((string) $data['name']),
            'type' => (string) $data['type'], 'is_active' => (string) $data['is_active'] === '1',
        ];
    }

    private function unitFrom(Request $request): int
    {
        $unitId = $request->validate(['unit_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)]], [], ['unit_id' => 'unit'])['unit_id'];

        return (int) $unitId;
    }

    private function firstUnitId(): int
    {
        return (int) (CashAccountController::unitOptions()[0]['value'] ?? 0);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function typeOptions(): array
    {
        return array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys(LedgerAccount::TYPES), LedgerAccount::TYPES);
    }
}
