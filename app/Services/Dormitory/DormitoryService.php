<?php

declare(strict_types=1);

namespace App\Services\Dormitory;

use App\Enums\StudentStatus;
use App\Models\DormitoryPlacement;
use App\Models\DormitoryRoom;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manajemen kamar asrama dan penempatan siswa (T-1606).
 */
final class DormitoryService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{unit_id: int, name: string, building: ?string, gender: string, capacity: int, is_active: bool}  $data
     */
    public function saveRoom(?DormitoryRoom $room, array $data, User $actor): DormitoryRoom
    {
        $duplicate = DormitoryRoom::query()
            ->where('unit_id', $data['unit_id'])
            ->where('name', $data['name'])
            ->when($room !== null, fn ($q) => $q->where('id', '!=', $room->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => 'Nama kamar sudah terdaftar pada unit ini.',
            ]);
        }

        return DB::transaction(function () use ($room, $data, $actor): DormitoryRoom {
            if ($room !== null) {
                $locked = DormitoryRoom::query()->lockForUpdate()->findOrFail($room->id);
                $occupied = $locked->activePlacements()->count();

                if ($data['capacity'] < $occupied) {
                    throw ValidationException::withMessages([
                        'capacity' => "Kapasitas tidak boleh kurang dari jumlah penghuni aktif ({$occupied}).",
                    ]);
                }

                if ($data['gender'] !== $locked->gender->value && $occupied > 0) {
                    throw ValidationException::withMessages([
                        'gender' => 'Jenis kelamin kamar tidak dapat diubah selama masih ada penghuni aktif.',
                    ]);
                }

                $room = $locked;
            }

            $before = $room?->only(['unit_id', 'name', 'building', 'gender', 'capacity', 'is_active']);
            $room ??= new DormitoryRoom;
            $room->fill($data)->save();

            $this->audit->record(
                $before === null ? 'dormitory_room.created' : 'dormitory_room.updated',
                $room,
                $before,
                $room->only(['unit_id', 'name', 'building', 'gender', 'capacity', 'is_active']),
                $actor->id,
            );

            return $room;
        });
    }

    public function deleteRoom(DormitoryRoom $room, User $actor): void
    {
        if ($room->activePlacements()->exists()) {
            throw ValidationException::withMessages([
                'room' => 'Kamar masih memiliki penghuni aktif. Keluarkan penghuni terlebih dahulu.',
            ]);
        }

        DB::transaction(function () use ($room, $actor): void {
            $this->audit->record('dormitory_room.deleted', $room, $room->only(['unit_id', 'name']), null, $actor->id);
            $room->delete();
        });
    }

    public function placeStudent(
        DormitoryRoom $room,
        Student $student,
        string $placedOn,
        ?string $notes,
        User $actor,
    ): DormitoryPlacement {
        return DB::transaction(function () use ($room, $student, $placedOn, $notes, $actor): DormitoryPlacement {
            /** @var DormitoryRoom $lockedRoom */
            $lockedRoom = DormitoryRoom::query()->lockForUpdate()->findOrFail($room->id);

            if (! $lockedRoom->is_active) {
                throw ValidationException::withMessages([
                    'dormitory_room_id' => 'Kamar asrama sedang tidak aktif.',
                ]);
            }

            if ($student->status !== StudentStatus::Active) {
                throw ValidationException::withMessages([
                    'student_id' => 'Hanya siswa berstatus aktif yang dapat ditempatkan di asrama.',
                ]);
            }

            if ($student->gender !== $lockedRoom->gender) {
                throw ValidationException::withMessages([
                    'student_id' => 'Jenis kelamin siswa tidak sesuai dengan kamar asrama.',
                ]);
            }

            $alreadyPlaced = DormitoryPlacement::query()
                ->where('student_id', $student->id)
                ->whereNull('left_on')
                ->exists();

            if ($alreadyPlaced) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa sudah menempati kamar asrama lain.',
                ]);
            }

            $occupied = $lockedRoom->activePlacements()->count();

            if ($occupied >= $lockedRoom->capacity) {
                throw ValidationException::withMessages([
                    'dormitory_room_id' => 'Kapasitas kamar asrama sudah penuh.',
                ]);
            }

            $placement = DormitoryPlacement::query()->create([
                'dormitory_room_id' => $lockedRoom->id,
                'student_id' => $student->id,
                'placed_on' => $placedOn,
                'notes' => $notes,
                'placed_by' => $actor->id,
            ]);

            $this->audit->record(
                'dormitory_placement.created',
                $placement,
                null,
                [
                    'dormitory_room_id' => $lockedRoom->id,
                    'student_id' => $student->id,
                    'placed_on' => $placedOn,
                ],
                $actor->id,
            );

            return $placement;
        });
    }

    public function removePlacement(DormitoryPlacement $placement, string $leftOn, User $actor): void
    {
        if ($placement->left_on !== null) {
            throw ValidationException::withMessages([
                'placement' => 'Penempatan ini sudah diakhiri.',
            ]);
        }

        if ($leftOn < $placement->placed_on->toDateString()) {
            throw ValidationException::withMessages([
                'left_on' => 'Tanggal keluar tidak boleh sebelum tanggal masuk.',
            ]);
        }

        DB::transaction(function () use ($placement, $leftOn, $actor): void {
            $before = ['left_on' => null];
            $placement->forceFill(['left_on' => $leftOn])->save();

            $this->audit->record(
                'dormitory_placement.ended',
                $placement,
                $before,
                ['left_on' => $leftOn],
                $actor->id,
            );
        });
    }
}
