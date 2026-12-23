<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Journal;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal manual: penyesuaian dan saldo awal. Harus seimbang (debit = kredit). Append-only; koreksi
 * lewat jurnal pembalik (ADR-037). Transaksi kas tidak dijurnal di sini, sudah diturunkan otomatis.
 */
final class JournalService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{ledger_account_id: int, debit: int, credit: int, memo: string|null}>  $lines
     */
    public function create(int $unitId, string $date, string $description, array $lines, User $actor): Journal
    {
        self::assertNotFuture($date);
        $this->assertBalanced($unitId, $lines);

        return DB::transaction(function () use ($unitId, $date, $description, $lines, $actor): Journal {
            $journal = Journal::query()->create([
                'unit_id' => $unitId, 'entry_date' => $date, 'description' => mb_substr($description, 0, 255), 'created_by' => $actor->id,
            ]);
            $this->finish($journal, $lines, 'journal.created', $actor);

            return $journal;
        });
    }

    public function reverse(Journal $journal, string $reason, User $actor): Journal
    {
        return DB::transaction(function () use ($journal, $reason, $actor): Journal {
            $locked = Journal::query()->whereKey($journal->id)->lockForUpdate()->firstOrFail();

            return $this->reverseLocked($locked, $reason, $actor);
        });
    }

    /**
     * Edit jurnal manual (ADR-078): jurnal lama dibalik lalu jurnal baru yang benar dicatat, satu transaksi.
     * Riwayat tetap append-only; keduanya tertaut di audit.
     *
     * @param  list<array{ledger_account_id: int, debit: int, credit: int, memo: string|null}>  $lines
     */
    public function amend(Journal $journal, string $date, string $description, array $lines, string $reason, User $actor): Journal
    {
        self::assertNotFuture($date);

        return DB::transaction(function () use ($journal, $date, $description, $lines, $reason, $actor): Journal {
            $locked = Journal::query()->whereKey($journal->id)->lockForUpdate()->firstOrFail();
            $this->assertBalanced((int) $locked->unit_id, $lines);

            $reversal = $this->reverseLocked($locked, 'Diedit: '.$reason, $actor);
            $new = Journal::query()->create([
                'unit_id' => $locked->unit_id, 'entry_date' => $date, 'description' => mb_substr($description, 0, 255), 'created_by' => $actor->id,
            ]);
            $this->finish($new, $lines, 'journal.amended', $actor, [
                'replaces' => $locked->id, 'replaces_number' => $locked->number, 'reversal' => $reversal->id, 'reason' => $reason,
            ]);

            return $new;
        });
    }

    /**
     * Pindah unit (ADR-079): jurnal yang salah unit dibalik di unit asal, lalu dicatat ulang di unit tujuan
     * dengan tanggal, keterangan, dan nominal yang sama. Akun dipetakan ke akun unit tujuan (kunci sistem
     * yang sama, atau kode + jenis yang sama); bila ada yang tidak ada padanannya, seluruhnya ditolak.
     */
    public function moveToUnit(Journal $journal, int $targetUnitId, string $reason, User $actor): Journal
    {
        return DB::transaction(function () use ($journal, $targetUnitId, $reason, $actor): Journal {
            $locked = Journal::query()->whereKey($journal->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->unit_id === $targetUnitId) {
                throw ValidationException::withMessages(['unit_id' => 'Pilih unit tujuan yang berbeda dari unit jurnal.']);
            }

            $sourceLines = $locked->lines()->orderBy('id')->get();
            $sourceAccounts = LedgerAccount::query()->whereIn('id', $sourceLines->pluck('ledger_account_id')->unique())->get()->keyBy('id');
            $targetAccounts = LedgerAccount::query()->where('unit_id', $targetUnitId)->where('is_active', true)->get();

            $lines = [];
            $missing = [];
            foreach ($sourceLines as $line) {
                $source = $sourceAccounts->get($line->ledger_account_id);
                $match = $source === null ? null : $targetAccounts->first(
                    fn (LedgerAccount $t): bool => $source->system_key !== null
                        ? $t->system_key === $source->system_key
                        : ($t->system_key === null && $t->code === $source->code && $t->type === $source->type),
                );
                if ($match === null) {
                    $missing[$line->ledger_account_id] = $source?->label() ?? '#'.$line->ledger_account_id;

                    continue;
                }
                $lines[] = ['ledger_account_id' => $match->id, 'debit' => $line->debit, 'credit' => $line->credit, 'memo' => $line->memo];
            }
            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'unit_id' => 'Unit tujuan belum punya akun padanan untuk: '.implode(', ', $missing).'. Buat akunnya dulu di Akun Rekening unit tujuan.',
                ]);
            }
            $this->assertBalanced($targetUnitId, $lines);

            $reversal = $this->reverseLocked($locked, 'Pindah unit: '.$reason, $actor);
            $new = Journal::query()->create([
                'unit_id' => $targetUnitId, 'entry_date' => $locked->entry_date->toDateString(), 'description' => $locked->description, 'created_by' => $actor->id,
            ]);
            $this->finish($new, $lines, 'journal.moved_unit', $actor, [
                'moved_from' => $locked->id, 'moved_from_number' => $locked->number, 'from_unit' => $locked->unit_id,
                'to_unit' => $targetUnitId, 'reversal' => $reversal->id, 'reason' => $reason,
            ]);

            return $new;
        });
    }

    private function reverseLocked(Journal $locked, string $reason, User $actor): Journal
    {
        if ($locked->reverses_journal_id !== null) {
            throw ValidationException::withMessages(['reason' => 'Jurnal pembalik tidak bisa dikoreksi lagi.']);
        }
        if (Journal::query()->where('reverses_journal_id', $locked->id)->exists()) {
            throw ValidationException::withMessages(['reason' => 'Jurnal ini sudah dikoreksi.']);
        }

        // Jurnal lama bertanggal masa depan (salah ketik tahun) dibalik pada tanggal yang sama agar saling
        // meniadakan; pembalik bertanggal hari ini akan menambah saldo sampai tanggal itu tiba.
        $reversal = Journal::query()->create([
            'unit_id' => $locked->unit_id,
            'entry_date' => max($locked->entry_date->toDateString(), CarbonImmutable::now(AppTimezone::name())->toDateString()),
            'description' => mb_substr('Koreksi: '.$locked->description, 0, 255),
            'reverses_journal_id' => $locked->id,
            'reversal_reason' => mb_substr($reason, 0, 255),
            'created_by' => $actor->id,
        ]);
        $lines = [];
        foreach ($locked->lines()->orderBy('id')->get() as $line) {
            $lines[] = ['ledger_account_id' => $line->ledger_account_id, 'debit' => $line->credit, 'credit' => $line->debit, 'memo' => $line->memo];
        }
        $this->finish($reversal, $lines, 'journal.reversed', $actor, ['reverses' => $locked->id, 'reason' => $reason]);

        return $reversal;
    }

    private static function assertNotFuture(string $date): void
    {
        $tz = AppTimezone::name();
        if (CarbonImmutable::parse($date, $tz)->toDateString() > CarbonImmutable::now($tz)->toDateString()) {
            throw ValidationException::withMessages(['entry_date' => 'Tanggal jurnal tidak boleh di masa depan. Periksa tahunnya.']);
        }
    }

    public static function numberFor(Journal $journal): string
    {
        return sprintf('JU/%s/%06d', $journal->entry_date->format('Y/m'), $journal->id);
    }

    /**
     * @param  list<array{ledger_account_id: int, debit: int, credit: int, memo: string|null}>  $lines
     * @param  array<string, mixed>  $extra
     */
    private function finish(Journal $journal, array $lines, string $action, User $actor, array $extra = []): void
    {
        foreach ($lines as $line) {
            $journal->lines()->create($line);
        }
        $journal->forceFill(['number' => self::numberFor($journal)])->save();
        $this->audit->record($action, $journal, null, ['number' => $journal->number, 'lines' => count($lines)] + $extra, $actor->id);
    }

    /**
     * @param  list<array{ledger_account_id: int, debit: int, credit: int, memo: string|null}>  $lines
     */
    private function assertBalanced(int $unitId, array $lines): void
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => 'Jurnal minimal terdiri dari dua baris.']);
        }
        $debit = 0;
        $credit = 0;
        foreach ($lines as $i => $line) {
            if (($line['debit'] > 0) === ($line['credit'] > 0)) {
                throw ValidationException::withMessages(["lines.$i.debit" => 'Isi salah satu: debit atau kredit (lebih dari nol).']);
            }
            $debit += $line['debit'];
            $credit += $line['credit'];
        }
        $ids = array_values(array_unique(array_map(static fn (array $l): int => $l['ledger_account_id'], $lines)));
        $valid = LedgerAccount::query()->whereIn('id', $ids)->where('unit_id', $unitId)->where('is_active', true)->count();
        if ($valid !== count($ids)) {
            throw ValidationException::withMessages(['lines' => 'Semua akun harus aktif dan milik unit yang dipilih.']);
        }
        if ($debit !== $credit) {
            throw ValidationException::withMessages(['lines' => 'Jurnal belum seimbang: total debit harus sama dengan total kredit.']);
        }
    }
}
