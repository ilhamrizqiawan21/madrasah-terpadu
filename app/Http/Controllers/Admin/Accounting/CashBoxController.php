<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Domain\Payments\MidtransChannel;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\CashBox;
use App\Models\CashBoxChannel;
use App\Models\CashEntry;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\LedgerAccountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akuntansi & Kas > Rekening Kas (ADR-050 butir 3).
 */
class CashBoxController extends Controller
{
    public function __construct(
        private readonly CashBoxService $cashBoxes,
        private readonly LedgerAccountService $ledgerAccounts,
    ) {}

    public function index(Request $request): Response
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = self::boundUnitId($actor);
        $unitId = $boundUnitId ?? ($request->integer('unit') ?: null);
        $kind = array_key_exists($request->string('kind')->toString(), CashBox::KINDS) ? $request->string('kind')->toString() : null;
        $search = trim($request->string('search')->toString());

        if ($unitId !== null) {
            $this->cashBoxes->ensureDefaults($unitId);
        } else {
            foreach (Unit::query()->where('is_active', true)->pluck('id') as $uid) {
                $this->cashBoxes->ensureDefaults((int) $uid);
            }
        }

        $query = CashBox::query()
            ->with(['unit:id,code,name', 'ledgerAccount:id,code,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($kind !== null, fn (Builder $q) => $q->where('kind', $kind))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('bank_name', "%{$search}%")
                ->orWhereLike('account_number', "%{$search}%")))
            ->orderBy('unit_id')
            ->orderByDesc('is_default')
            ->orderBy('kind')
            ->orderBy('name')
            ->orderBy('id');

        $boxes = $query->get();
        foreach ($boxes as $b) {
            if ($b->ledger_account_id === null) {
                $b->setRelation('ledgerAccount', $this->ledgerAccounts->ensureCashBoxAccount($b));
            }
        }

        $balances = $this->cashBoxes->balancesByUnit($unitId);
        $used = $boxes->isEmpty()
            ? []
            : CashEntry::query()
                ->whereIn('cash_box_id', $boxes->pluck('id')->all())
                ->distinct()
                ->pluck('cash_box_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->flip()
                ->all();

        $channelRules = CashBoxChannel::query()
            ->with(['unit:id,code,name', 'cashBox:id,name,is_active'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('unit_id')
            ->orderBy('channel')
            ->get();

        $channelOptions = array_map(
            fn (string $k, string $v): array => ['value' => $k, 'label' => "{$v} ({$k})"],
            array_keys(MidtransChannel::LABELS),
            MidtransChannel::LABELS,
        );

        return Inertia::render('admin/accounting/cash-boxes', [
            'rows' => $boxes->map(fn (CashBox $b): array => [
                'id' => $b->id,
                'unit_id' => $b->unit_id,
                'unit_name' => $b->unit->name,
                'unit_code' => $b->unit->code,
                'kind' => $b->kind,
                'kind_label' => $b->kindLabel(),
                'name' => $b->name,
                'bank_name' => $b->bank_name,
                'account_number' => $b->account_number,
                'ledger_account' => $b->ledgerAccount?->label(),
                'balance' => $balances[$b->id] ?? 0,
                'is_active' => $b->is_active,
                'is_default' => $b->is_default,
                'used' => isset($used[$b->id]),
            ])->values()->all(),
            'channelRules' => $channelRules->map(fn (CashBoxChannel $r): array => [
                'id' => $r->id,
                'unit_id' => $r->unit_id,
                'unit_code' => $r->unit->code,
                'unit_name' => $r->unit->name,
                'channel' => $r->channel,
                'channel_label' => MidtransChannel::label($r->channel),
                'cash_box_id' => $r->cash_box_id,
                'cash_box_name' => $r->cashBox->name,
                'cash_box_active' => $r->cashBox->is_active,
            ])->values()->all(),
            'unmappedChannels' => $this->cashBoxes->detectedUnmappedChannels($unitId),
            'channelOptions' => $channelOptions,
            'activeCashBoxesByUnit' => $this->cashBoxes->activeOptionsByUnit($unitId),
            'filters' => ['search' => $search, 'unit' => $unitId, 'kind' => $kind],
            'unitScoped' => $boundUnitId !== null,
            'unitOptions' => self::scopedUnitOptions($boundUnitId),
            'kindOptions' => array_map(
                fn (string $k, string $v): array => ['value' => $k, 'label' => $v],
                array_keys(CashBox::KINDS),
                CashBox::KINDS,
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = self::boundUnitId($actor);

        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'kind' => ['required', Rule::in(array_keys(CashBox::KINDS))],
            'name' => ['required', 'string', 'max:100', Rule::unique('cash_boxes', 'name')->where('unit_id', $request->integer('unit_id'))],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ], [], [
            'unit_id' => 'unit',
            'kind' => 'jenis rekening',
            'name' => 'nama rekening',
            'bank_name' => 'nama bank',
            'account_number' => 'nomor rekening',
            'is_active' => 'status',
            'is_default' => 'bawaan',
        ]);

        if ($boundUnitId !== null && (int) $data['unit_id'] !== $boundUnitId) {
            abort(403);
        }

        $this->cashBoxes->create([
            'unit_id' => (int) $data['unit_id'],
            'kind' => (string) $data['kind'],
            'name' => (string) $data['name'],
            'bank_name' => $data['bank_name'] ?? null,
            'account_number' => $data['account_number'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'is_default' => (bool) ($data['is_default'] ?? false),
        ], $actor);

        return CashAccountController::done('Rekening kas ditambahkan.');
    }

    public function update(Request $request, CashBox $cashBox): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $this->authorizeUnit($actor, $cashBox);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(CashBox::KINDS))],
            'name' => ['required', 'string', 'max:100', Rule::unique('cash_boxes', 'name')->where('unit_id', $cashBox->unit_id)->ignore($cashBox->id)],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ], [], [
            'kind' => 'jenis rekening',
            'name' => 'nama rekening',
            'bank_name' => 'nama bank',
            'account_number' => 'nomor rekening',
            'is_active' => 'status',
            'is_default' => 'bawaan',
        ]);

        $this->cashBoxes->update($cashBox, [
            'kind' => (string) $data['kind'],
            'name' => (string) $data['name'],
            'bank_name' => $data['bank_name'] ?? null,
            'account_number' => $data['account_number'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? $cashBox->is_active),
            'is_default' => (bool) ($data['is_default'] ?? $cashBox->is_default),
        ], $actor);

        return CashAccountController::done('Rekening kas diperbarui.');
    }

    public function toggleActive(Request $request, CashBox $cashBox): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $this->authorizeUnit($actor, $cashBox);

        $updated = $this->cashBoxes->toggleActive($cashBox, $actor);

        return CashAccountController::done($updated->is_active ? 'Rekening diaktifkan.' : 'Rekening dinonaktifkan.');
    }

    public function setDefault(Request $request, CashBox $cashBox): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $this->authorizeUnit($actor, $cashBox);

        $this->cashBoxes->setDefault($cashBox, $actor);

        return CashAccountController::done("{$cashBox->name} dijadikan rekening bawaan.");
    }

    public function destroy(Request $request, CashBox $cashBox): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $this->authorizeUnit($actor, $cashBox);

        $this->cashBoxes->delete($cashBox, $actor);

        return CashAccountController::done('Rekening kas dihapus.');
    }

    public function saveChannel(Request $request): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = self::boundUnitId($actor);

        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'channel' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/i'],
            'cash_box_id' => ['required', 'integer', Rule::exists('cash_boxes', 'id')],
        ], [], [
            'unit_id' => 'unit',
            'channel' => 'kanal pembayaran',
            'cash_box_id' => 'rekening tujuan',
        ]);

        if ($boundUnitId !== null && (int) $data['unit_id'] !== $boundUnitId) {
            abort(403);
        }

        $this->cashBoxes->setChannelRule(
            (int) $data['unit_id'],
            (string) $data['channel'],
            (int) $data['cash_box_id'],
            $actor,
        );

        return CashAccountController::done('Aturan kanal Midtrans disimpan.');
    }

    public function destroyChannel(Request $request, CashBoxChannel $channelRule): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = self::boundUnitId($actor);
        if ($boundUnitId !== null && $channelRule->unit_id !== $boundUnitId) {
            abort(403);
        }

        $this->cashBoxes->deleteChannelRule($channelRule, $actor);

        return CashAccountController::done('Aturan kanal Midtrans dihapus.');
    }

    public static function boundUnitId(User $user): ?int
    {
        if ($user->hasAnyRole([Role::Admin->value, Role::FoundationAdvisor->value])) {
            return null;
        }

        $profileUnitId = $user->staffProfile()->value('unit_id');

        return $profileUnitId !== null ? (int) $profileUnitId : null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function scopedUnitOptions(?int $boundUnitId): array
    {
        return array_values(Unit::query()
            ->where('is_active', true)
            ->when($boundUnitId !== null, fn (Builder $q) => $q->where('id', $boundUnitId))
            ->orderBy('id')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} — {$u->name}"])
            ->values()
            ->all());
    }

    private function authorizeUnit(User $actor, CashBox $cashBox): void
    {
        $boundUnitId = self::boundUnitId($actor);
        if ($boundUnitId !== null && $cashBox->unit_id !== $boundUnitId) {
            abort(403);
        }
    }
}
