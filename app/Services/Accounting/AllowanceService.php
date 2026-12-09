<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AcademicYear;
use App\Models\AllowanceType;
use App\Models\Classroom;
use App\Models\StaffAllowance;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Master tunjangan (ADR-073): jenis, penugasan berriwayat, dan perhitungan tunjangan yang
 * berlaku untuk satu pegawai pada satu bulan gaji.
 */
final class AllowanceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, default_amount: int, source: string, unit_id: int|null, is_active: bool}  $data
     */
    public function saveType(array $data, User $actor, ?AllowanceType $type = null): AllowanceType
    {
        $duplicate = AllowanceType::query()->where('name', $data['name'])->where('unit_id', $data['unit_id'])
            ->when($type !== null, fn ($q) => $q->whereKeyNot($type?->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'Sudah ada jenis tunjangan dengan nama ini.']);
        }

        return DB::transaction(function () use ($data, $actor, $type): AllowanceType {
            if ($type === null) {
                $type = AllowanceType::query()->create($data);
                $this->audit->record('allowance_type.created', $type, null, $data, $actor->id);
            } else {
                $before = $type->only(array_keys($data));
                $type->update($data);
                $this->audit->record('allowance_type.updated', $type, $before, $data, $actor->id);
            }

            return $type;
        });
    }

    /**
     * Menugaskan satu jenis ke banyak pegawai. Pegawai yang masih punya penugasan jenis yang sama
     * pada rentang itu dilewati. Mengembalikan jumlah penugasan baru.
     *
     * @param  list<int>  $staffIds
     */
    public function assign(AllowanceType $type, array $staffIds, ?int $amount, CarbonImmutable $startsOn, ?CarbonImmutable $endsOn, User $actor): int
    {
        if ($type->source === AllowanceType::HOMEROOM) {
            throw ValidationException::withMessages(['allowance_type_id' => 'Tunjangan wali kelas diberikan otomatis, tidak perlu ditugaskan.']);
        }
        if (! $type->is_active) {
            throw ValidationException::withMessages(['allowance_type_id' => 'Jenis tunjangan ini nonaktif.']);
        }
        if ($endsOn !== null && $endsOn->lt($startsOn)) {
            throw ValidationException::withMessages(['ends_on' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.']);
        }

        $staff = StaffProfile::query()->whereIn('id', $staffIds)->whereNotNull('unit_id')
            ->when($type->unit_id !== null, fn ($q) => $q->where('unit_id', $type->unit_id))->get();
        if ($staff->count() !== count(array_unique($staffIds))) {
            throw ValidationException::withMessages(['staff_ids' => 'Ada pegawai yang tidak ditemukan atau berbeda unit dengan jenis tunjangan ini.']);
        }

        return DB::transaction(function () use ($type, $staff, $amount, $startsOn, $endsOn, $actor): int {
            $created = 0;
            foreach ($staff as $s) {
                $overlap = StaffAllowance::query()->where('allowance_type_id', $type->id)->where('staff_profile_id', $s->id)
                    ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $startsOn->toDateString()))
                    ->when($endsOn !== null, fn ($q) => $q->whereDate('starts_on', '<=', $endsOn?->toDateString()))
                    ->exists();
                if ($overlap) {
                    continue;
                }
                $row = StaffAllowance::query()->create([
                    'allowance_type_id' => $type->id, 'staff_profile_id' => $s->id, 'amount' => $amount,
                    'starts_on' => $startsOn->toDateString(), 'ends_on' => $endsOn?->toDateString(), 'assigned_by' => $actor->id,
                ]);
                $this->audit->record('staff_allowance.assigned', $row, null, ['type' => $type->name, 'staff_profile_id' => $s->id, 'amount' => $amount], $actor->id);
                $created++;
            }

            return $created;
        });
    }

    /** Mengakhiri penugasan (riwayat tetap tersimpan). */
    public function end(StaffAllowance $assignment, CarbonImmutable $endsOn, User $actor): void
    {
        if ($endsOn->lt($assignment->starts_on)) {
            throw ValidationException::withMessages(['ends_on' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.']);
        }
        $before = ['ends_on' => $assignment->ends_on?->toDateString()];
        $assignment->update(['ends_on' => $endsOn->toDateString()]);
        $this->audit->record('staff_allowance.ended', $assignment, $before, ['ends_on' => $endsOn->toDateString()], $actor->id);
    }

    /**
     * Tunjangan yang berlaku untuk pegawai pada bulan gaji (penugasan manual + wali kelas).
     *
     * @return list<array{allowance_type_id: int, name: string, amount: int}>
     */
    public function forMonth(StaffProfile $staff, CarbonImmutable $period): array
    {
        return $this->forMonthMany(collect([$staff]), $period)[$staff->id] ?? [];
    }

    /**
     * @param  Collection<int, StaffProfile>  $staff
     * @return array<int, list<array{allowance_type_id: int, name: string, amount: int}>>
     */
    public function forMonthMany(Collection $staff, CarbonImmutable $period): array
    {
        $first = $period->startOfMonth()->toDateString();
        $last = $period->endOfMonth()->toDateString();
        $ids = $staff->pluck('id')->all();

        $manual = StaffAllowance::query()->with('type')->whereIn('staff_profile_id', $ids)
            ->whereDate('starts_on', '<=', $last)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $first))
            ->whereHas('type', fn ($q) => $q->where('is_active', true)->where('source', AllowanceType::MANUAL))
            ->orderBy('id')->get()->groupBy('staff_profile_id');

        $homeroomTypes = AllowanceType::query()->where('is_active', true)->where('source', AllowanceType::HOMEROOM)->orderBy('id')->get();
        $homeroomUsers = [];
        if ($homeroomTypes->isNotEmpty()) {
            $year = AcademicYear::query()->where('is_active', true)->first();
            if ($year !== null) {
                $homeroomUsers = Classroom::query()->where('academic_year_id', $year->id)->where('is_active', true)
                    ->whereIn('homeroom_teacher_id', $staff->pluck('user_id')->all())
                    ->distinct()->pluck('homeroom_teacher_id')->map(fn (mixed $id): int => (int) $id)->all();
            }
        }

        $result = [];
        foreach ($staff as $s) {
            $lines = [];
            /** @var Collection<int, StaffAllowance> $mine */
            $mine = $manual->get($s->id, collect());
            foreach ($mine as $a) {
                if ($a->type->unit_id !== null && $a->type->unit_id !== $s->unit_id) {
                    continue;
                }
                $lines[] = ['allowance_type_id' => $a->allowance_type_id, 'name' => $a->type->name, 'amount' => $a->effectiveAmount()];
            }
            if (in_array($s->user_id, $homeroomUsers, true)) {
                foreach ($homeroomTypes as $t) {
                    if ($t->unit_id === null || $t->unit_id === $s->unit_id) {
                        $lines[] = ['allowance_type_id' => $t->id, 'name' => $t->name, 'amount' => $t->default_amount];
                    }
                }
            }
            $result[$s->id] = $lines;
        }

        return $result;
    }
}
