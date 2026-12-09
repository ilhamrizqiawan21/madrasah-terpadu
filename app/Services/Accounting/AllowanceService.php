<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Events\PayrollMasterChanged;
use App\Models\AcademicYear;
use App\Models\AllowanceType;
use App\Models\Classroom;
use App\Models\PayrollSlip;
use App\Models\PayrollSlipAllowance;
use App\Models\StaffAllowance;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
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
    private bool $silent = false;

    public function __construct(private readonly AuditLogger $audit) {}

    /** Draf gaji bulan ini disegarkan otomatis setiap kali master atau penugasan berubah (ADR-077). */
    private function changed(User $actor): void
    {
        if (! $this->silent) {
            PayrollMasterChanged::dispatch($actor->id);
        }
    }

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

        $result = DB::transaction(function () use ($data, $actor, $type): AllowanceType {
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
        $this->changed($actor);

        return $result;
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

        $result = DB::transaction(function () use ($type, $staff, $amount, $startsOn, $endsOn, $actor): int {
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
        $this->changed($actor);

        return $result;
    }

    /** Mengubah nominal khusus dan masa berlaku penugasan; tidak boleh tumpang tindih dengan penugasan lain jenis yang sama. */
    public function updateAssignment(StaffAllowance $assignment, ?int $amount, CarbonImmutable $startsOn, ?CarbonImmutable $endsOn, User $actor): StaffAllowance
    {
        if ($endsOn !== null && $endsOn->lt($startsOn)) {
            throw ValidationException::withMessages(['ends_on' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.']);
        }

        $result = DB::transaction(function () use ($assignment, $amount, $startsOn, $endsOn, $actor): StaffAllowance {
            $overlap = StaffAllowance::query()->where('allowance_type_id', $assignment->allowance_type_id)
                ->where('staff_profile_id', $assignment->staff_profile_id)->whereKeyNot($assignment->id)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $startsOn->toDateString()))
                ->when($endsOn !== null, fn ($q) => $q->whereDate('starts_on', '<=', $endsOn?->toDateString()))
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['starts_on' => 'Rentang ini tumpang tindih dengan penugasan lain untuk jenis dan pegawai yang sama.']);
            }
            $before = ['amount' => $assignment->amount, 'starts_on' => $assignment->starts_on->toDateString(), 'ends_on' => $assignment->ends_on?->toDateString()];
            $assignment->update(['amount' => $amount, 'starts_on' => $startsOn->toDateString(), 'ends_on' => $endsOn?->toDateString()]);
            $this->audit->record('staff_allowance.updated', $assignment, $before, ['amount' => $amount, 'starts_on' => $startsOn->toDateString(), 'ends_on' => $endsOn?->toDateString()], $actor->id);

            return $assignment;
        });
        $this->changed($actor);

        return $result;
    }

    /** Penugasan boleh dihapus selama belum tercatat di slip yang sudah dibayar atau dibatalkan. */
    public function assignmentDeletable(StaffAllowance $assignment): bool
    {
        return ! PayrollSlipAllowance::query()->where('allowance_type_id', $assignment->allowance_type_id)
            ->whereHas('slip', fn ($q) => $q->where('staff_profile_id', $assignment->staff_profile_id)->where('status', '!=', PayrollSlip::DRAFT))->exists();
    }

    public function deleteAssignment(StaffAllowance $assignment, User $actor): void
    {
        if (! $this->assignmentDeletable($assignment)) {
            throw ValidationException::withMessages(['assignment' => 'Penugasan ini sudah tercatat di slip yang dibayar. Akhiri saja agar riwayat tetap utuh.']);
        }
        $this->audit->record('staff_allowance.deleted', $assignment, ['type' => $assignment->allowance_type_id, 'staff_profile_id' => $assignment->staff_profile_id, 'amount' => $assignment->amount], null, $actor->id);
        $assignment->delete();
        $this->changed($actor);
    }

    /** Jenis boleh dihapus selama belum pernah ditugaskan dan belum tercatat di slip mana pun. */
    public function typeDeletable(AllowanceType $type): bool
    {
        return ! StaffAllowance::query()->where('allowance_type_id', $type->id)->exists()
            && ! PayrollSlipAllowance::query()->where('allowance_type_id', $type->id)->exists();
    }

    public function deleteType(AllowanceType $type, User $actor): void
    {
        if (! $this->typeDeletable($type)) {
            throw ValidationException::withMessages(['type' => 'Jenis ini sudah pernah ditugaskan atau tercatat di slip. Nonaktifkan saja agar riwayat tetap utuh.']);
        }
        $this->audit->record('allowance_type.deleted', $type, ['name' => $type->name, 'default_amount' => $type->default_amount], null, $actor->id);
        $type->delete();
        $this->changed($actor);
    }

    /**
     * Ceklis jabatan di form pegawai: mencentang membuat penugasan mulai hari ini (nominal mengikuti master),
     * mencabut centang mengakhirinya. Penugasan lain (nominal khusus, masa lampau) tidak disentuh.
     *
     * @param  list<int>  $typeIds
     */
    public function syncChecklist(StaffProfile $staff, array $typeIds, User $actor): void
    {
        $typeIds = array_values(array_unique($typeIds));
        if ($staff->unit_id === null) {
            if ($typeIds !== []) {
                throw ValidationException::withMessages(['allowance_type_ids' => 'Pilih unit pegawai dulu sebelum memberi tunjangan jabatan.']);
            }

            return;
        }

        $today = CarbonImmutable::now(AppTimezone::name())->startOfDay();
        $allowed = AllowanceType::query()->where('source', AllowanceType::MANUAL)
            ->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $staff->unit_id))->pluck('id')->all();
        if (array_diff($typeIds, $allowed) !== []) {
            throw ValidationException::withMessages(['allowance_type_ids' => 'Ada jenis tunjangan yang tidak berlaku untuk unit pegawai ini.']);
        }

        $current = StaffAllowance::query()->where('staff_profile_id', $staff->id)->whereDate('starts_on', '<=', $today->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today->toDateString()))
            ->whereIn('allowance_type_id', $allowed)->get()->groupBy('allowance_type_id');

        $this->silent = true;
        try {
            DB::transaction(function () use ($staff, $typeIds, $current, $allowed, $today, $actor): void {
                foreach ($typeIds as $id) {
                    if ($current->has($id)) {
                        continue;
                    }
                    $type = AllowanceType::query()->findOrFail($id);
                    $this->assign($type, [$staff->id], null, $today, null, $actor);
                }
                foreach ($allowed as $id) {
                    if (in_array($id, $typeIds, true) || ! $current->has($id)) {
                        continue;
                    }
                    foreach ($current->get($id) as $row) {
                        if ($row->starts_on->gte($today) && $this->assignmentDeletable($row)) {
                            $this->deleteAssignment($row, $actor);
                        } else {
                            $this->end($row, $row->starts_on->gt($today->subDay()) ? $row->starts_on : $today->subDay(), $actor);
                        }
                    }
                }
            });
        } finally {
            $this->silent = false;
        }
        $this->changed($actor);
    }

    /**
     * Id jenis tunjangan manual yang sedang berlaku untuk pegawai (isi ceklis).
     *
     * @return list<int>
     */
    public function checkedTypeIds(StaffProfile $staff): array
    {
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();

        return array_values(StaffAllowance::query()->where('staff_profile_id', $staff->id)->whereDate('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->whereHas('type', fn ($q) => $q->where('source', AllowanceType::MANUAL))
            ->pluck('allowance_type_id')->map(fn (mixed $id): int => (int) $id)->unique()->all());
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
        $this->changed($actor);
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
