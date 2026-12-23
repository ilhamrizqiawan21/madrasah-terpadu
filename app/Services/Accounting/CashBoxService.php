<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Domain\Payments\MidtransChannel;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Models\CashBox;
use App\Models\CashBoxChannel;
use App\Models\CashEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\PaymentOrder;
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
        private readonly ManualJournalCashService $manualCash,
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
     * Saldo bersih per rekening: Buku Kas + jurnal manual (ADR-084), dua kueri agregat (tanpa N+1).
     *
     * @return array<int, int> cash_box_id => saldo
     */
    public function balancesByUnit(?int $unitId = null): array
    {
        $balances = CashEntry::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->whereNotNull('cash_box_id')
            ->groupBy('cash_box_id')
            ->selectRaw("cash_box_id, SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END) AS balance")
            ->pluck('balance', 'cash_box_id')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();
        foreach ($this->manualCash->balances($unitId) as $boxId => $amount) {
            $balances[$boxId] = ($balances[$boxId] ?? 0) + $amount;
        }

        return $balances;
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
            if ($ledgerAccountId !== null && JournalLine::query()->where('ledger_account_id', $ledgerAccountId)->exists()) {
                throw ValidationException::withMessages(['cash_box' => 'Rekening ini sudah dipakai di jurnal. Nonaktifkan saja agar riwayat tetap utuh.']);
            }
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

    /**
     * Pilih rekening tujuan untuk transaksi berdasarkan aturan kanal Midtrans per unit;
     * bila belum dipetakan atau rekening nonaktif, jatuh ke rekening bawaan unit.
     */
    public function resolveForChannel(int $unitId, ?string $channel, string $fallbackKind = CashBox::KIND_BANK): CashBox
    {
        $normalized = $channel !== null ? strtolower(trim($channel)) : '';
        if ($normalized !== '') {
            $rule = CashBoxChannel::query()
                ->with('cashBox')
                ->where('unit_id', $unitId)
                ->where('channel', $normalized)
                ->first();

            $mapped = $rule?->cashBox;
            if ($mapped instanceof CashBox && $mapped->unit_id === $unitId && $mapped->is_active) {
                if ($mapped->ledger_account_id === null) {
                    $this->ledgerAccounts->ensureCashBoxAccount($mapped);
                }

                return $mapped;
            }
        }

        return $this->defaultFor($unitId, $fallbackKind);
    }

    /**
     * Simpan atau perbarui aturan pemetaan kanal Midtrans -> rekening untuk satu unit.
     * Hanya memengaruhi pembayaran berikutnya (entri Buku Kas lama tidak diubah).
     */
    public function setChannelRule(int $unitId, string $channel, int $cashBoxId, User $actor): CashBoxChannel
    {
        $normalized = strtolower(trim($channel));
        if ($normalized === '') {
            throw ValidationException::withMessages(['channel' => 'Kode kanal wajib diisi.']);
        }

        return DB::transaction(function () use ($unitId, $normalized, $cashBoxId, $actor): CashBoxChannel {
            $box = CashBox::query()->whereKey($cashBoxId)->first();
            if (! $box instanceof CashBox || $box->unit_id !== $unitId || ! $box->is_active) {
                throw ValidationException::withMessages(['cash_box_id' => 'Rekening tujuan harus aktif dan milik unit yang sama.']);
            }

            $existing = CashBoxChannel::query()
                ->where('unit_id', $unitId)
                ->where('channel', $normalized)
                ->first();

            $before = $existing instanceof CashBoxChannel
                ? ['unit_id' => $existing->unit_id, 'channel' => $existing->channel, 'cash_box_id' => $existing->cash_box_id]
                : null;

            $rule = CashBoxChannel::query()->updateOrCreate(
                ['unit_id' => $unitId, 'channel' => $normalized],
                ['cash_box_id' => $box->id],
            );

            $this->audit->record(
                'cash_box_channel.saved',
                $rule,
                $before,
                ['unit_id' => $rule->unit_id, 'channel' => $rule->channel, 'cash_box_id' => $rule->cash_box_id],
                $actor->id,
            );

            return $rule;
        });
    }

    public function deleteChannelRule(CashBoxChannel $rule, User $actor): void
    {
        DB::transaction(function () use ($rule, $actor): void {
            $locked = CashBoxChannel::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $this->audit->record(
                'cash_box_channel.deleted',
                $locked,
                ['unit_id' => $locked->unit_id, 'channel' => $locked->channel, 'cash_box_id' => $locked->cash_box_id],
                null,
                $actor->id,
            );
            $locked->delete();
        });
    }

    /**
     * Daftar kanal Midtrans yang sudah tercatat di pembayaran tetapi belum memiliki aturan di unit terkait.
     *
     * @return list<array{unit_id: int, unit_code: string, unit_name: string, channel: string, channel_label: string, tx_count: int}>
     */
    public function detectedUnmappedChannels(?int $unitId = null): array
    {
        $mappedKeys = CashBoxChannel::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->get(['unit_id', 'channel'])
            ->mapWithKeys(fn (CashBoxChannel $r): array => ["{$r->unit_id}:{$r->channel}" => true])
            ->all();

        $units = Unit::query()
            ->when($unitId !== null, fn (Builder $q) => $q->where('id', $unitId))
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $rows = Payment::query()
            ->join('students', 'students.id', '=', 'payments.student_id')
            ->whereNotNull('payments.channel')
            ->when($unitId !== null, fn (Builder $q) => $q->where('students.unit_id', $unitId))
            ->selectRaw('students.unit_id AS unit_id, payments.channel AS channel, COUNT(*) AS tx_count')
            ->groupBy('students.unit_id', 'payments.channel')
            ->orderBy('students.unit_id')
            ->orderBy('payments.channel')
            ->get();

        /** @var array<string, int> $counts "unit_id:channel" => jumlah transaksi */
        $counts = [];
        foreach ($rows as $row) {
            $key = (int) $row->getAttribute('unit_id').':'.(string) $row->getAttribute('channel');
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row->getAttribute('tx_count');
        }

        // Isi saldo dan biaya PPDB online tidak membuat baris payments: baca kanal dari Get Status order lunas.
        $orders = PaymentOrder::query()
            ->leftJoin('students', 'students.id', '=', 'payment_orders.student_id')
            ->leftJoin('ppdb_applicants', 'ppdb_applicants.id', '=', 'payment_orders.ppdb_applicant_id')
            ->where('payment_orders.status', PaymentOrderStatus::Paid->value)
            ->whereIn('payment_orders.purpose', [PaymentOrderPurpose::WalletTopup->value, PaymentOrderPurpose::PpdbFee->value, PaymentOrderPurpose::PpdbEntranceFee->value])
            ->when($unitId !== null, fn (Builder $q) => $q->whereRaw('COALESCE(students.unit_id, ppdb_applicants.unit_id) = ?', [$unitId]))
            ->select(['payment_orders.id', 'payment_orders.last_status_payload'])
            ->selectRaw('COALESCE(students.unit_id, ppdb_applicants.unit_id) AS order_unit_id')
            ->lazyById(500, 'payment_orders.id', 'id');
        foreach ($orders as $order) {
            $channel = MidtransChannel::fromStatus($order->last_status_payload ?? []);
            $orderUnitId = $order->getAttribute('order_unit_id');
            if ($channel === null || $orderUnitId === null) {
                continue;
            }
            $key = (int) $orderUnitId.':'.$channel;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        ksort($counts);
        $unmapped = [];
        foreach ($counts as $key => $count) {
            [$uId, $ch] = explode(':', $key, 2);
            $uId = (int) $uId;
            if (isset($mappedKeys["{$uId}:{$ch}"])) {
                continue;
            }
            $unit = $units->get($uId);
            if (! $unit instanceof Unit) {
                continue;
            }
            $unmapped[] = [
                'unit_id' => $uId,
                'unit_code' => $unit->code,
                'unit_name' => $unit->name,
                'channel' => $ch,
                'channel_label' => MidtransChannel::label($ch),
                'tx_count' => $count,
            ];
        }

        return $unmapped;
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
