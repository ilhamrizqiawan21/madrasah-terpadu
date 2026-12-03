<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\LedgerAccount;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penulis tunggal rekening kas/bank/gateway per unit (ADR-050 butir 3).
 * Menjaga aturan: tepat satu rekening bawaan per (unit_id, kind), rekening bawaan tidak bisa
 * dinonaktifkan, dan rekening yang sudah dipakai di cash_entries tidak bisa dihapus.
 */
final class CashBoxService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerAccountService $ledgerAccounts,
    ) {}

    /**
     * Pastikan unit memiliki rekening bawaan Kas Tunai Bendahara dan Bank Resmi Unit beserta akun 1-1xx.
     */
    public function ensureDefaults(int $unitId): void
    {
        if (! Unit::query()->whereKey($unitId)->exists()) {
            return;
        }

        $defaults = [
            ['kind' => CashBox::KIND_CASH, 'name' => 'Kas Tunai Bendahara'],
            ['kind' => CashBox::KIND_BANK, 'name' => 'Bank Resmi Unit'],
        ];

        foreach ($defaults as $def) {
            $hasDefault = CashBox::query()
                ->where('unit_id', $unitId)
                ->where('kind', $def['kind'])
                ->where('is_default', true)
                ->exists();

            if (! $hasDefault) {
                $existing = CashBox::query()
                    ->where('unit_id', $unitId)
                    ->where('name', $def['name'])
                    ->first();

                if ($existing instanceof CashBox) {
                    $existing->forceFill(['is_default' => true, 'is_active' => true])->save();
                    $box = $existing;
                } else {
                    $box = CashBox::query()->create([
                        'unit_id' => $unitId,
                        'kind' => $def['kind'],
                        'name' => $def['name'],
                        'is_active' => true,
                        'is_default' => true,
                    ]);
                }

                $this->ledgerAccounts->ensureCashBoxAccount($box);
            }
        }
    }

    /**
     * Rekening bawaan untuk penulis otomatis tanpa formulir ('cash' -> kas bawaan, selain itu -> bank bawaan).
     */
    public function defaultFor(int $unitId, string $kind): CashBox
    {
        $normalized = $kind === CashBox::KIND_CASH ? CashBox::KIND_CASH : CashBox::KIND_BANK;

        $box = CashBox::query()
            ->where('unit_id', $unitId)
            ->where('kind', $normalized)
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();

        if (! $box instanceof CashBox) {
            $this->ensureDefaults($unitId);
            $box = CashBox::query()
                ->where('unit_id', $unitId)
                ->where('kind', $normalized)
                ->where('is_default', true)
                ->where('is_active', true)
                ->first();
        }

        if (! $box instanceof CashBox) {
            $box = CashBox::query()
                ->where('unit_id', $unitId)
                ->where('kind', $normalized)
                ->where('is_active', true)
                ->orderBy('id')
                ->firstOrFail();
        }

        if ($box->ledger_account_id === null) {
            $this->ledgerAccounts->ensureCashBoxAccount($box);
        }

        return $box;
    }

    /**
     * Daftar rekening aktif per unit untuk pemilih formulir.
     *
     * @return array<int, list<array{id: int, unit_id: int, kind: string, name: string, is_default: bool}>>
     */
    public function activeOptionsByUnit(?int $unitId = null): array
    {
        if ($unitId !== null) {
            $this->ensureDefaults($unitId);
        } else {
            foreach (Unit::query()->where('is_active', true)->pluck('id') as $activeUnitId) {
                $this->ensureDefaults((int) $activeUnitId);
            }
        }

        $query = CashBox::query()
            ->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderByDesc('is_default')
            ->orderBy('kind')
            ->orderBy('name')
            ->orderBy('id');

        $grouped = [];
        foreach ($query->get(['id', 'unit_id', 'kind', 'name', 'is_default']) as $b) {
            $grouped[$b->unit_id][] = [
                'id' => $b->id,
                'unit_id' => $b->unit_id,
                'kind' => $b->kind,
                'name' => $b->name,
                'is_default' => $b->is_default,
            ];
        }

        return $grouped;
    }

    /**
     * @return list<array{id: int, unit_id: int, kind: string, name: string, is_default: bool}>
     */
    public function activeOptionsForUnit(int $unitId): array
    {
        $this->ensureDefaults($unitId);

        return $this->activeOptionsByUnit($unitId)[$unitId] ?? [];
    }

    /**
     * Saldo bersih per rekening dalam satu kueri agregat (tanpa N+1).
     *
     * @return array<int, int> cash_box_id => saldo
     */
    public function balancesByUnit(?int $unitId = null): array
    {
        return CashEntry::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->whereNotNull('cash_box_id')
            ->groupBy('cash_box_id')
            ->selectRaw("cash_box_id, SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END) AS balance")
            ->pluck('balance', 'cash_box_id')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();
    }

    /**
     * @param  array{unit_id: int, kind: string, name: string, bank_name?: string|null, account_number?: string|null, is_active: bool, is_default: bool}  $data
     */
    public function create(array $data, User $actor): CashBox
    {
        return DB::transaction(function () use ($data, $actor): CashBox {
            $isDefault = (bool) $data['is_default'];
            $isActive = $isDefault ? true : (bool) $data['is_active'];

            if ($isDefault) {
                CashBox::query()
                    ->where('unit_id', $data['unit_id'])
                    ->where('kind', $data['kind'])
                    ->lockForUpdate()
                    ->update(['is_default' => false]);
            }

            $box = CashBox::query()->create([
                'unit_id' => $data['unit_id'],
                'kind' => $data['kind'],
                'name' => trim($data['name']),
                'bank_name' => self::clean($data['bank_name'] ?? null),
                'account_number' => self::clean($data['account_number'] ?? null),
                'is_active' => $isActive,
                'is_default' => $isDefault,
            ]);

            $this->ledgerAccounts->ensureCashBoxAccount($box);

            $this->audit->record('cash_box.created', $box, null, [
                'unit_id' => $box->unit_id,
                'kind' => $box->kind,
                'name' => $box->name,
                'is_default' => $box->is_default,
            ], $actor->id);

            return $box->fresh() ?? $box;
        });
    }

    /**
     * @param  array{kind: string, name: string, bank_name?: string|null, account_number?: string|null, is_active: bool, is_default: bool}  $data
     */
    public function update(CashBox $box, array $data, User $actor): CashBox
    {
        return DB::transaction(function () use ($box, $data, $actor): CashBox {
            $locked = CashBox::query()->whereKey($box->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_default && ! $data['is_active']) {
                throw ValidationException::withMessages(['is_active' => 'Rekening bawaan tidak bisa dinonaktifkan.']);
            }
            if ($locked->is_default && ! $data['is_default']) {
                throw ValidationException::withMessages(['is_default' => 'Rekening bawaan tidak bisa dicabut langsung; jadikan rekening lain yang sejenis sebagai bawaan.']);
            }
            if ($locked->is_default && $data['kind'] !== $locked->kind) {
                throw ValidationException::withMessages(['kind' => 'Jenis rekening bawaan tidak bisa diubah.']);
            }
            if ($data['kind'] !== $locked->kind && CashEntry::query()->where('cash_box_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['kind' => 'Jenis rekening tidak bisa diubah karena sudah dipakai di Buku Kas.']);
            }

            $isDefault = (bool) $data['is_default'];
            $isActive = $isDefault ? true : (bool) $data['is_active'];
            $newName = trim($data['name']);

            if ($isDefault) {
                CashBox::query()
                    ->where('unit_id', $locked->unit_id)
                    ->where('kind', $data['kind'])
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
                    ->update(['is_default' => false]);
            }

            $before = $locked->only(['kind', 'name', 'bank_name', 'account_number', 'is_active', 'is_default']);
            $nameChanged = $newName !== $locked->name;

            $locked->fill([
                'kind' => $data['kind'],
                'name' => $newName,
                'bank_name' => self::clean($data['bank_name'] ?? null),
                'account_number' => self::clean($data['account_number'] ?? null),
                'is_active' => $isActive,
                'is_default' => $isDefault,
            ])->save();

            if ($locked->ledger_account_id === null) {
                $this->ledgerAccounts->ensureCashBoxAccount($locked);
            } elseif ($nameChanged) {
                LedgerAccount::query()->whereKey($locked->ledger_account_id)->update(['name' => $newName]);
            }

            $this->audit->record('cash_box.updated', $locked, $before, $locked->only(array_keys($before)), $actor->id);

            return $locked->fresh() ?? $locked;
        });
    }

    public function setDefault(CashBox $box, User $actor): CashBox
    {
        return DB::transaction(function () use ($box, $actor): CashBox {
            $locked = CashBox::query()->whereKey($box->id)->lockForUpdate()->firstOrFail();

            CashBox::query()
                ->where('unit_id', $locked->unit_id)
                ->where('kind', $locked->kind)
                ->where('id', '!=', $locked->id)
                ->lockForUpdate()
                ->update(['is_default' => false]);

            $locked->forceFill(['is_default' => true, 'is_active' => true])->save();

            $this->audit->record('cash_box.set_default', $locked, null, [
                'unit_id' => $locked->unit_id,
                'kind' => $locked->kind,
                'name' => $locked->name,
            ], $actor->id);

            return $locked;
        });
    }

    public function toggleActive(CashBox $box, User $actor): CashBox
    {
        return DB::transaction(function () use ($box, $actor): CashBox {
            $locked = CashBox::query()->whereKey($box->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_default && $locked->is_active) {
                throw ValidationException::withMessages(['is_active' => 'Rekening bawaan tidak bisa dinonaktifkan.']);
            }

            $before = ['is_active' => $locked->is_active];
            $locked->forceFill(['is_active' => ! $locked->is_active])->save();

            $this->audit->record('cash_box.toggled', $locked, $before, ['is_active' => $locked->is_active], $actor->id);

            return $locked;
        });
    }

    public function delete(CashBox $box, User $actor): void
    {
        DB::transaction(function () use ($box, $actor): void {
            $locked = CashBox::query()->whereKey($box->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_default) {
                throw ValidationException::withMessages(['cash_box' => 'Rekening bawaan tidak bisa dihapus.']);
            }
            if (CashEntry::query()->where('cash_box_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['cash_box' => 'Rekening ini sudah dipakai di Buku Kas. Nonaktifkan saja agar riwayat tetap utuh.']);
            }

            $ledgerAccountId = $locked->ledger_account_id;
            $this->audit->record('cash_box.deleted', $locked, $locked->only(['unit_id', 'kind', 'name']), null, $actor->id);
            $locked->delete();

            if ($ledgerAccountId !== null) {
                $ledger = LedgerAccount::query()->find($ledgerAccountId);
                if ($ledger instanceof LedgerAccount && $ledger->system_key === null && ! CashBox::query()->where('ledger_account_id', $ledger->id)->exists()) {
                    $ledger->delete();
                }
            }
        });
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
