<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Events\PayrollMasterChanged;
use App\Models\JpRate;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Master tarif per JP dan penerapan massal ke profil pegawai (ADR-074 butir 6).
 */
final class JpRateService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, amount: int, unit_id: int|null, employment_status: string|null, is_active: bool}  $data
     */
    public function save(array $data, User $actor, ?JpRate $rate = null): JpRate
    {
        $duplicate = JpRate::query()->where('name', $data['name'])->where('unit_id', $data['unit_id'])->where('employment_status', $data['employment_status'])
            ->when($rate !== null, fn ($q) => $q->whereKeyNot($rate?->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'Sudah ada tarif dengan nama ini.']);
        }

        $saved = DB::transaction(function () use ($data, $actor, $rate): JpRate {
            if ($rate === null) {
                $rate = JpRate::query()->create($data);
                $this->audit->record('jp_rate.created', $rate, null, $data, $actor->id);
            } else {
                $before = $rate->only(array_keys($data));
                $rate->update($data);
                $this->audit->record('jp_rate.updated', $rate, $before, $data, $actor->id);
            }

            return $rate;
        });
        PayrollMasterChanged::dispatch($actor->id);

        return $saved;
    }

    /** Tarif hanya disalin ke profil pegawai, jadi menghapusnya tidak mengubah slip maupun tarif yang sudah diterapkan. */
    public function delete(JpRate $rate, User $actor): void
    {
        $this->audit->record('jp_rate.deleted', $rate, ['name' => $rate->name, 'amount' => $rate->amount], null, $actor->id);
        $rate->delete();
        PayrollMasterChanged::dispatch($actor->id);
    }

    /**
     * Mengisi tarif per JP profil pegawai terpilih dengan nominal master. Slip yang sudah ada tidak berubah.
     *
     * @param  list<int>  $staffIds
     */
    public function apply(JpRate $rate, array $staffIds, User $actor): int
    {
        if (! $rate->is_active) {
            throw ValidationException::withMessages(['jp_rate_id' => 'Tarif ini nonaktif.']);
        }
        $staff = StaffProfile::query()->whereIn('id', $staffIds)
            ->when($rate->unit_id !== null, fn ($q) => $q->where('unit_id', $rate->unit_id))->get();
        if ($staff->count() !== count(array_unique($staffIds))) {
            throw ValidationException::withMessages(['staff_ids' => 'Ada pegawai yang tidak ditemukan atau berbeda unit dengan tarif ini.']);
        }

        $changedIds = [];
        $count = DB::transaction(function () use ($rate, $staff, $actor, &$changedIds): int {
            $changed = 0;
            foreach ($staff as $s) {
                if ($s->hourly_rate === $rate->amount) {
                    continue;
                }
                $before = $s->hourly_rate;
                $s->update(['hourly_rate' => $rate->amount]);
                $this->audit->record('jp_rate.applied', $s, ['hourly_rate' => $before], ['hourly_rate' => $rate->amount, 'jp_rate_id' => $rate->id], $actor->id);
                $changedIds[] = $s->id;
                $changed++;
            }

            return $changed;
        });
        if ($changedIds !== []) {
            PayrollMasterChanged::dispatch($actor->id, $changedIds);
        }

        return $count;
    }

    /**
     * Tarif per JP yang berlaku untuk tiap pegawai (id profil). Tarif di profil pegawai (bila > 0) menang;
     * selain itu dipakai master aktif yang paling spesifik (unit cocok bernilai 2, status cocok bernilai 1; seri: yang terbaru).
     *
     * @param  Collection<int, StaffProfile>  $staff
     * @return array<int, int>
     */
    public function effectiveRates(Collection $staff): array
    {
        $rates = JpRate::query()->where('is_active', true)->orderByDesc('id')->get();
        $out = [];
        foreach ($staff as $s) {
            if ($s->hourly_rate > 0) {
                $out[$s->id] = $s->hourly_rate;

                continue;
            }
            $bestAmount = 0;
            $bestScore = -1;
            foreach ($rates as $r) {
                if (($r->unit_id !== null && $r->unit_id !== $s->unit_id) || ($r->employment_status !== null && $r->employment_status !== $s->employment_status?->value)) {
                    continue;
                }
                $score = ($r->unit_id !== null ? 2 : 0) + ($r->employment_status !== null ? 1 : 0);
                if ($score > $bestScore) {
                    $bestAmount = $r->amount;
                    $bestScore = $score;
                }
            }
            $out[$s->id] = $bestAmount;
        }

        return $out;
    }
}
